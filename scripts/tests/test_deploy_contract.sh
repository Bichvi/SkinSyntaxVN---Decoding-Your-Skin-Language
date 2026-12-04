#!/usr/bin/env bash
set -euo pipefail

repo=$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)
root=$(mktemp -d /tmp/skinsyntax-deploy-test.XXXXXXXX)
trap 'rm -rf "$root"' EXIT
app=$root/app
candidate=$root/candidate
fakebin=$root/bin
log=$root/docker.log
config=$root/deploy.conf
interpolation=$root/smtp.env
printf "SMTP_PASS='fixture only'\n" >"$interpolation"
chmod 600 "$interpolation"
mkdir -p "$app/.deploy/current-config" "$candidate" "$fakebin"
: >"$app/.env"

files=(
  docker-compose.yml docker-compose.prod.yml docker-compose.web.prod.yml
  docker-compose.cache.prod.yml docker-compose.logging.prod.yml
  docker-compose.auth.prod.yml docker-compose.agent.prod.yml docker-compose.voice.prod.yml
)
for file in "${files[@]}"; do
  cp "$repo/$file" "$app/$file"
  cp "$repo/$file" "$app/.deploy/current-config/$file"
  cp "$repo/$file" "$candidate/$file"
done
cat >"$config" <<EOF
SKINSYNTAX_COMPOSE_PROJECT=skinsyntax
SKINSYNTAX_GHCR_VISIBILITY=public
SKINSYNTAX_PRODUCTION_COMPOSE_FILES=(
  $app/docker-compose.yml
  $app/docker-compose.prod.yml
  $app/docker-compose.web.prod.yml
  $app/docker-compose.cache.prod.yml
  $app/docker-compose.logging.prod.yml
  $app/docker-compose.auth.prod.yml
  $app/docker-compose.agent.prod.yml
  $app/docker-compose.voice.prod.yml
)
SKINSYNTAX_EXTERNAL_OVERLAYS=()
SKINSYNTAX_EXTERNAL_OVERLAY_SHA256=()
SKINSYNTAX_INTERPOLATION_ENV_FILES=( $interpolation )
SKINSYNTAX_INTERPOLATION_ENV_SHA256=( $(sha256sum "$interpolation" | awk '{print $1}') )
EOF
sha256sum "$config" "$app/.env" "$interpolation" >"$app/.deploy/host-inputs.sha256"
printf '%s\n' caddy nginx php-backend ai-service chromadb redis neo4j >"$app/.deploy/required-services"
cp "$repo/docker-compose.images.prod.yml" "$candidate/docker-compose.images.prod.yml"
cp "$repo/docker-compose.images.prod.yml" "$app/.deploy/docker-compose.images.prod.yml"

old_sha=1111111111111111111111111111111111111111
new_sha=2222222222222222222222222222222222222222
new_digest=aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa
keys=(EDGE_IMAGE PHP_IMAGE WEB_IMAGE AI_IMAGE AI_IDOL_IMAGE AI_IDOL_AGENT_IMAGE VOICE_IMAGE LIVEKIT_IMAGE)
for key in "${keys[@]}"; do
  name=${key%_IMAGE}
  name=${name,,}
  name=${name//_/-}
  printf '%s=ghcr.io/test/skinsyntax-%s:sha-%s\n' "$key" "$name" "$old_sha" >>"$app/.deploy/current.env"
done
printf 'RELEASE_SHA=%s\n' "$old_sha" >>"$app/.deploy/current.env"

cat >"$fakebin/docker" <<'EOF'
#!/usr/bin/env bash
set -euo pipefail
printf '%s\n' "$*" >>"$DOCKER_TEST_LOG"
if [[ ${1:-} == compose && ${2:-} == version ]]; then exit 0; fi
if [[ ${1:-} == info ]]; then
  if [[ $* == *DockerRootDir* ]]; then printf '%s\n' "$DOCKER_TEST_APP"; else printf 'x86_64\n'; fi
  exit 0
fi
if [[ ${1:-} == compose ]]; then
  if [[ " $* " == *' config --images '* ]]; then
    printf 'ghcr.io/test/skinsyntax-test\n'
  fi
  if [[ " $* " == *' config --format json '* ]]; then
    printf '{"name":"skinsyntax","services":{'
    separator=
    for service in caddy nginx php-backend ai-service chromadb redis neo4j; do
      printf '%s"%s":{"image":"ghcr.io/test/skinsyntax-test"}' "$separator" "$service"
      separator=,
    done
    printf '}}\n'
  fi
  if [[ " $* " == *' pull '* ]]; then : >"$DOCKER_TEST_APP/pulled"; fi
  if [[ " $* " == *' up -d '* && -f "$DOCKER_TEST_APP/arm-http-failure" ]]; then
    rm -f "$DOCKER_TEST_APP/arm-http-failure"
    printf '3\n' >"$DOCKER_TEST_APP/fail-next-http"
  fi
  if [[ " $* " == *' up -d '* && -f "$DOCKER_TEST_APP/fail-next-up" ]]; then
    rm -f "$DOCKER_TEST_APP/fail-next-up"
    exit 1
  fi
  if [[ " $* " == *' ps -q '* ]]; then printf 'cid-%s\n' "${!#}"; fi
  exit 0
fi
if [[ ${1:-} == ps && " $* " == *'--format'* ]]; then
  printf '%s\n' caddy nginx php-backend ai-service chromadb redis neo4j
  exit 0
fi
if [[ ${1:-} == ps && " $* " == *'-q'* ]]; then
  if [[ $* == *'name='* && ${DOCKER_TEST_SPLIT_RENDERER_OUTPUT:-0} == 1 ]]; then
    printf 'cid-renderer\n'
    /bin/sleep 0.05
    printf 'cid-extra\n'
    exit 0
  fi
  for arg in "$@"; do
    if [[ $arg == label=com.docker.compose.service=* ]]; then
      printf 'cid-%s\n' "${arg##*=}"
      exit 0
    fi
  done
  printf '%s\n' cid-caddy cid-nginx cid-php-backend cid-ai-service cid-chromadb cid-redis cid-neo4j
  exit 0
fi
if [[ ${1:-} == inspect ]]; then
  format=${3:-}
  id=${4:-}
  case "$format" in
    *'.Mounts'*) printf 'sha256:aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa []\n' ;;
    *'.Name'*) printf '/%s\n' "${id#cid-}" ;;
    *'compose.service'*) printf '%s\n' "${id#cid-}" ;;
    *'.State.Status'*) printf 'running\n' ;;
    *'.State.Health'*) printf 'healthy\n' ;;
    *'.RestartCount'*) printf '0\n' ;;
    *'.Config.Image'*) printf 'legacy/%s:current\n' "${id#cid-}" ;;
  esac
  exit 0
fi
if [[ ${1:-} == image && ${2:-} == inspect && ${3:-} == -f ]]; then
  printf 'sha256:aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa\n'
  exit 0
fi
if [[ ${1:-} == logs ]]; then exit 0; fi
if [[ ${1:-} == exec ]]; then
  [[ " $* " == *' redis-cli ping '* ]] && printf 'PONG\n'
  exit 0
fi
if [[ ${1:-} == image && ${2:-} == ls ]]; then exit 0; fi
if [[ ${1:-} == image && ${2:-} == rm ]]; then exit 0; fi
exit 0
EOF
cat >"$fakebin/df" <<'EOF'
#!/usr/bin/env bash
free=${TEST_FREE_MB:-20000}
if [[ -f "$DOCKER_TEST_APP/pulled" ]]; then free=${TEST_AFTER_PULL_MB:-$free}; fi
printf 'Filesystem 1048576-blocks Used Available Capacity Mounted on\nmock 30000 10000 %s 34%% /\n' "$free"
EOF
cat >"$fakebin/curl" <<'EOF'
#!/usr/bin/env bash
if [[ -f "$DOCKER_TEST_APP/fail-next-http" ]]; then
  count=$(<"$DOCKER_TEST_APP/fail-next-http")
  if ((count > 1)); then
    printf '%s\n' "$((count - 1))" >"$DOCKER_TEST_APP/fail-next-http"
  else
    rm -f "$DOCKER_TEST_APP/fail-next-http"
  fi
  exit 22
fi
exit 0
EOF
cat >"$fakebin/install" <<'EOF'
#!/usr/bin/env bash
set -euo pipefail
if [[ ${1:-} == -d ]]; then
  shift
  [[ ${1:-} == -m ]] && shift 2
  mkdir -p "$1"
  exit 0
fi
[[ ${1:-} == -m ]] && shift 2
cp "$1" "$2"
EOF
cat >"$fakebin/flock" <<'EOF'
#!/usr/bin/env bash
exit 0
EOF
cat >"$fakebin/sleep" <<'EOF'
#!/usr/bin/env bash
exit 0
EOF
cat >"$fakebin/stat" <<'EOF'
#!/usr/bin/env bash
if [[ $* == *'%u:%a'* ]]; then printf '0:644\n'
elif [[ $2 == '%a' ]]; then printf '600\n'
else printf '1\n'; fi
EOF
chmod +x "$fakebin/docker" "$fakebin/df" "$fakebin/curl" "$fakebin/install" "$fakebin/flock" "$fakebin/sleep" "$fakebin/stat"

export PATH="$fakebin:$PATH"
export DOCKER_TEST_LOG=$log
export DOCKER_TEST_APP=$app
export SKINSYNTAX_REQUIRED_SERVICES='caddy nginx php-backend ai-service chromadb redis neo4j'
export SKINSYNTAX_DEPLOY_CONFIG=$config
export SKINSYNTAX_DEPLOY_STATE_DIR=$app/.deploy

bash "$repo/scripts/deploy.sh" \
  --release-sha "$new_sha" \
  --app-dir "$app" \
  --compose-dir "$candidate" \
  --compose-overlay "$candidate/docker-compose.images.prod.yml" \
  --required-free-mb 4096 \
  --image "PHP_IMAGE=ghcr.io/test/skinsyntax-php:sha-$new_sha@sha256:$new_digest" \
  --image "AI_IMAGE=ghcr.io/test/skinsyntax-ai:sha-$new_sha@sha256:$new_digest"

grep -q "PHP_IMAGE=ghcr.io/test/skinsyntax-php:sha-$new_sha@sha256:$new_digest" "$app/.deploy/current.env"
grep -q "PHP_IMAGE=ghcr.io/test/skinsyntax-php:sha-$old_sha" "$app/.deploy/previous.env"
grep -Eq 'pull ai-service php-backend$' "$log"
grep -q -- "--env-file $interpolation" "$log"
grep -Eq 'up -d --no-deps --no-build --pull never ai-service php-backend$' "$log"
if grep -Eq '(pull|up -d).*(search-worker|catalog-worker)' "$log"; then exit 1; fi
if grep -Eq '(^| )(build|down|prune|image rm|volume rm|volume prune)( |$)' "$log"; then exit 1; fi

: >"$log"
bash "$repo/scripts/deploy.sh" --rollback --app-dir "$app" --required-free-mb 4096
grep -q "PHP_IMAGE=ghcr.io/test/skinsyntax-php:sha-$old_sha" "$app/.deploy/current.env"
grep -Eq 'up -d --no-deps --no-build .*php-backend' "$log"
if grep -Eq '(^| )(build|down|prune|image rm|volume rm|volume prune)( |$)' "$log"; then exit 1; fi

# Simulate a hard interruption after containers/config started changing but
# before the transaction state was committed. A rollback invocation must first
# restore the last committed snapshot and leave no in-progress marker.
cp "$app/.deploy/current.env" "$app/.deploy/recovery.env"
cp "$app/.deploy/docker-compose.images.prod.yml" "$app/.deploy/recovery-compose.images.prod.yml"
mkdir -p "$app/.deploy/recovery-config"
for file in "${files[@]}"; do cp "$app/.deploy/current-config/$file" "$app/.deploy/recovery-config/$file"; done
printf '%s\n' caddy nginx php-backend ai-service chromadb redis neo4j >"$app/.deploy/recovery-services"
printf 'deploy interrupted\n' >"$app/.deploy/deploy-in-progress"
sed -i "s/sha-$old_sha/sha-$new_sha/" "$app/.deploy/current.env"
: >"$log"
bash "$repo/scripts/deploy.sh" --rollback --app-dir "$app" --required-free-mb 4096
grep -q "PHP_IMAGE=ghcr.io/test/skinsyntax-php:sha-$old_sha" "$app/.deploy/current.env"
[[ ! -e "$app/.deploy/deploy-in-progress" ]]
grep -Eq 'up -d --no-deps --no-build .*php-backend' "$log"
if grep -Eq '(^| )(build|down|prune|image rm|volume rm|volume prune)( |$)' "$log"; then exit 1; fi

# Configuration-only rollback must reconcile services even with identical refs.
printf '\n# candidate-only marker\n' >>"$candidate/docker-compose.prod.yml"
bash "$repo/scripts/deploy.sh" --release-sha "$new_sha" --app-dir "$app" \
  --compose-dir "$candidate" --compose-overlay "$candidate/docker-compose.images.prod.yml" --reconcile-config
grep -q candidate-only "$app/.deploy/current-config/docker-compose.prod.yml"
bash "$repo/scripts/deploy.sh" --rollback --app-dir "$app"
if grep -q candidate-only "$app/.deploy/current-config/docker-compose.prod.yml"; then exit 1; fi

# Failure during recreation must return nonzero and restore committed state.
: >"$app/fail-next-up"
if bash "$repo/scripts/deploy.sh" --release-sha "$new_sha" --app-dir "$app" \
  --compose-dir "$candidate" --compose-overlay "$candidate/docker-compose.images.prod.yml" \
  --image "PHP_IMAGE=ghcr.io/test/skinsyntax-php:sha-$new_sha@sha256:$new_digest"; then exit 1; fi
[[ ! -e "$app/.deploy/deploy-in-progress" ]]
grep -q "PHP_IMAGE=ghcr.io/test/skinsyntax-php:sha-$old_sha" "$app/.deploy/current.env"

# HTTP health failure after recreation must also restore the committed release.
: >"$app/arm-http-failure"
if bash "$repo/scripts/deploy.sh" --release-sha "$new_sha" --app-dir "$app" \
  --compose-dir "$candidate" --compose-overlay "$candidate/docker-compose.images.prod.yml" \
  --image "PHP_IMAGE=ghcr.io/test/skinsyntax-php:sha-$new_sha@sha256:$new_digest"; then exit 1; fi
[[ ! -e "$app/.deploy/deploy-in-progress" ]]
grep -q "PHP_IMAGE=ghcr.io/test/skinsyntax-php:sha-$old_sha" "$app/.deploy/current.env"

: >"$log"
if TEST_FREE_MB=100 bash "$repo/scripts/deploy.sh" --release-sha "$new_sha" --app-dir "$app" \
  --compose-dir "$candidate" --compose-overlay "$candidate/docker-compose.images.prod.yml" --reconcile-config; then exit 1; fi
if grep -Eq '( pull | up -d )' "$log"; then exit 1; fi

# Before pull needs the full release budget. After pull only 2 GiB is needed.
# 3000 MiB after pull is below the 8192 MiB pre-pull budget but must succeed.
rm -f "$app/pulled"
: >"$log"
TEST_FREE_MB=10000 TEST_AFTER_PULL_MB=3000 bash "$repo/scripts/deploy.sh" \
  --release-sha "$new_sha" --app-dir "$app" --compose-dir "$candidate" \
  --compose-overlay "$candidate/docker-compose.images.prod.yml" --required-free-mb 8192 \
  --image "PHP_IMAGE=ghcr.io/test/skinsyntax-php:sha-$new_sha@sha256:$new_digest"
grep -q "PHP_IMAGE=ghcr.io/test/skinsyntax-php:sha-$new_sha@sha256:$new_digest" "$app/.deploy/current.env"
grep -Eq 'pull php-backend$' "$log"
grep -Eq 'up -d --no-deps --no-build --pull never php-backend$' "$log"
bash "$repo/scripts/deploy.sh" --rollback --app-dir "$app"

# Too little space before pull must leave containers and release state alone.
rm -f "$app/pulled"
: >"$log"
if TEST_FREE_MB=7000 bash "$repo/scripts/deploy.sh" --release-sha "$new_sha" \
  --app-dir "$app" --compose-dir "$candidate" \
  --compose-overlay "$candidate/docker-compose.images.prod.yml" --required-free-mb 8192 \
  --image "PHP_IMAGE=ghcr.io/test/skinsyntax-php:sha-$new_sha@sha256:$new_digest"; then exit 1; fi
if grep -Eq '( pull | up -d )' "$log"; then exit 1; fi
[[ ! -e "$app/.deploy/deploy-in-progress" ]]

# Below 2 GiB after pull must fail before touching containers.
rm -f "$app/pulled"
: >"$log"
if TEST_FREE_MB=10000 TEST_AFTER_PULL_MB=2000 bash "$repo/scripts/deploy.sh" \
  --release-sha "$new_sha" --app-dir "$app" --compose-dir "$candidate" \
  --compose-overlay "$candidate/docker-compose.images.prod.yml" --required-free-mb 8192 \
  --image "PHP_IMAGE=ghcr.io/test/skinsyntax-php:sha-$new_sha@sha256:$new_digest"; then exit 1; fi
grep -Eq 'pull php-backend$' "$log"
if grep -Eq ' up -d ' "$log"; then exit 1; fi
grep -q "PHP_IMAGE=ghcr.io/test/skinsyntax-php:sha-$old_sha" "$app/.deploy/current.env"
[[ ! -e "$app/.deploy/deploy-in-progress" ]]

# GitHub and host must agree on package visibility before any release work.
: >"$log"
if bash "$repo/scripts/deploy.sh" --release-sha "$new_sha" --app-dir "$app" \
  --compose-dir "$candidate" --compose-overlay "$candidate/docker-compose.images.prod.yml" \
  --expected-registry-visibility private --reconcile-config; then exit 1; fi
if grep -Eq '( pull | up -d )' "$log"; then exit 1; fi

# Every host-managed override is checksum-locked. Drift fails before pull/up.
cp "$config" "$config.clean"
external=$root/external.override.yml
printf 'services: {}\n' >"$external"
cat >>"$config" <<EOF
SKINSYNTAX_PRODUCTION_COMPOSE_FILES+=( $external )
SKINSYNTAX_EXTERNAL_OVERLAYS=( $external )
SKINSYNTAX_EXTERNAL_OVERLAY_SHA256=( aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa )
EOF
sha256sum "$config" "$app/.env" >"$app/.deploy/host-inputs.sha256"
: >"$log"
if bash "$repo/scripts/deploy.sh" --release-sha "$new_sha" --app-dir "$app" \
  --compose-dir "$candidate" --compose-overlay "$candidate/docker-compose.images.prod.yml" \
  --reconcile-config; then exit 1; fi
if grep -Eq '( pull | up -d )' "$log"; then exit 1; fi
cp "$config.clean" "$config"

echo 'deploy and rollback contract passed'
: >"$log"
printf "SMTP_PASS='changed fixture'\n" >"$interpolation"
if bash "$repo/scripts/deploy.sh" --rollback --app-dir "$app"; then exit 1; fi
if grep -Eq '( pull | up -d )' "$log"; then exit 1; fi
echo 'interpolation drift blocks deployment and rollback without container changes'

# A successful build is not approval to discard source-only production fixes.
# The first legacy-to-image cutover must name the exact reviewed release.
cp "$config.clean" "$config"
printf "SMTP_PASS='fixture only'\n" >"$interpolation"
sha256sum "$config" "$app/.env" "$interpolation" >"$app/.deploy/host-inputs.sha256"
# docker ps can produce output in more than one write. Early-closing head under
# pipefail must not turn a valid baseline into a SIGPIPE or nested rollback.
DOCKER_TEST_SPLIT_RENDERER_OUTPUT=1 bash "$repo/scripts/deploy.sh" --release-sha "$new_sha" --app-dir "$app" \
  --compose-dir "$candidate" --compose-overlay "$candidate/docker-compose.images.prod.yml" --reconcile-config
bash "$repo/scripts/deploy.sh" --rollback --app-dir "$app"
echo 'split Docker output is drained safely'
sed -i 's/^RELEASE_SHA=.*/RELEASE_SHA=legacy-bootstrap/' "$app/.deploy/current.env"
args=()
for key in "${keys[@]}"; do
    args+=(--image "$key=ghcr.io/test/skinsyntax-test:sha-$new_sha@sha256:$new_digest")
done
: >"$log"
if bash "$repo/scripts/deploy.sh" --release-sha "$new_sha" --app-dir "$app" \
  --compose-dir "$candidate" --compose-overlay "$candidate/docker-compose.images.prod.yml" "${args[@]}" \
  >"$root/first-cutover.log" 2>&1; then exit 1; fi
grep -q 'lacks reviewed production/source equivalence' "$root/first-cutover.log"
if grep -Eq '( pull | up -d )' "$log"; then exit 1; fi
echo 'first image cutover requires explicit source equivalence approval'
