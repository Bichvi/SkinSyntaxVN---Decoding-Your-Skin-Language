#!/usr/bin/env bash
# Deploy pre-built GHCR images without rebuilding on EC2 or touching persistent data.
set -Eeuo pipefail

release_sha=
expected_base_sha=
app_dir=${SKINSYNTAX_APP_DIR:-/home/ubuntu/SkinSyntaxVN---Decoding-Your-Skin-Language}
production_url=${SKINSYNTAX_PRODUCTION_URL:-https://skinsyntaxvn.app}
compose_overlay=
compose_dir=
required_free_mb=4096
readonly operating_reserve_mb=2048
reconcile_config=0
rollback_requested=0
declare -A requested_images=()

usage() {
    cat <<'EOF'
Usage:
  deploy.sh --release-sha <40-hex> --compose-overlay <file> [options]
  deploy.sh --rollback [--app-dir <path>] [--production-url <url>]

Options:
  --image KEY=REFERENCE       Repeat for each changed image group.
  --required-free-mb N       Pre-pull budget: compressed + uncompressed + 2 GiB.
  --reconcile-config         Reconcile running services after Compose changes.
  --app-dir PATH             Existing production checkout.
  --compose-dir PATH         Release bundle containing all Compose files.
  --production-url URL       Public HTTPS smoke target.

The script never runs docker compose down, docker system prune, volume removal,
database migration, database reset, or an EC2-side image build.
EOF
}

die() { printf '[deploy] ERROR: %s\n' "$*" >&2; exit 1; }
log() { printf '[deploy] %s\n' "$*"; }

while (($#)); do
    case "$1" in
        --release-sha) (($# >= 2)) || die '--release-sha requires a value'; release_sha=$2; shift 2 ;;
        --expected-base-sha) (($# >= 2)) || die '--expected-base-sha requires a value'; expected_base_sha=$2; shift 2 ;;
        --app-dir) (($# >= 2)) || die '--app-dir requires a value'; app_dir=$2; shift 2 ;;
        --compose-dir) (($# >= 2)) || die '--compose-dir requires a value'; compose_dir=$2; shift 2 ;;
        --production-url) (($# >= 2)) || die '--production-url requires a value'; production_url=$2; shift 2 ;;
        --compose-overlay) (($# >= 2)) || die '--compose-overlay requires a value'; compose_overlay=$2; shift 2 ;;
        --required-free-mb) (($# >= 2)) || die '--required-free-mb requires a value'; required_free_mb=$2; shift 2 ;;
        --image)
            (($# >= 2)) || die '--image requires KEY=REFERENCE'
            pair=$2; key=${pair%%=*}; value=${pair#*=}
            [[ $pair == *=* && $key =~ ^(EDGE_IMAGE|PHP_IMAGE|WEB_IMAGE|AI_IMAGE|AI_IDOL_IMAGE|AI_IDOL_AGENT_IMAGE|VOICE_IMAGE|LIVEKIT_IMAGE)$ ]] \
                || die "unsupported image key: $key"
            [[ $value =~ ^ghcr\.io/[a-z0-9._/-]+:sha-[a-f0-9]{40}@sha256:[a-f0-9]{64}$ ]] \
                || die "image must be a GHCR commit tag pinned to a sha256 digest: $key"
            requested_images[$key]=$value
            shift 2
            ;;
        --reconcile-config) reconcile_config=1; shift ;;
        --rollback) rollback_requested=1; shift ;;
        -h|--help) usage; exit 0 ;;
        *) die "unknown argument: $1" ;;
    esac
done

[[ $app_dir == /* && -d $app_dir && ! -L $app_dir ]] || die "invalid app directory: $app_dir"
[[ $production_url =~ ^https://[A-Za-z0-9.-]+(:[0-9]+)?(/.*)?$ ]] || die 'production URL must use HTTPS'
[[ $required_free_mb =~ ^[0-9]+$ && $required_free_mb -ge 2048 ]] || die 'required free space must be at least 2048 MB'
command -v docker >/dev/null || die 'docker is not installed'
command -v curl >/dev/null || die 'curl is not installed'
docker compose version >/dev/null || die 'Docker Compose v2 is required'
[[ $(uname -m) == x86_64 ]] || die 'production EC2 must use x86_64 for linux/amd64 images'
docker_arch=$(docker info --format '{{.Architecture}}')
[[ $docker_arch == x86_64 || $docker_arch == amd64 ]] || die "Docker architecture must be amd64, got: $docker_arch"
docker_root=$(docker info --format '{{.DockerRootDir}}')
[[ -d $docker_root && $(stat -c %d "$docker_root") == "$(stat -c %d "$app_dir")" ]] \
    || die 'Docker data and application must be on the audited filesystem; review disk gate for this host'

state_dir=${SKINSYNTAX_DEPLOY_STATE_DIR:-$app_dir/.deploy}
[[ $state_dir == "$app_dir"/* ]] || die 'deploy state must be inside the application directory'
install -d -m 700 "$state_dir"
exec 9>"$state_dir/production.lock"
flock -n 9 || die 'another production deployment is running'

current_env=$state_dir/current.env
previous_env=$state_dir/previous.env
candidate_env=$state_dir/candidate.env
managed_overlay=$state_dir/docker-compose.images.prod.yml
previous_overlay=$state_dir/previous-compose.images.prod.yml
current_config=$state_dir/current-config
previous_config=$state_dir/previous-config
recovery_env=$state_dir/recovery.env
recovery_overlay=$state_dir/recovery-compose.images.prod.yml
recovery_config=$state_dir/recovery-config
recovery_services=$state_dir/recovery-services
transaction_marker=$state_dir/deploy-in-progress
runtime_env=$app_dir/.env
[[ -f $runtime_env && ! -L $runtime_env ]] || die 'runtime .env is missing or is a symlink'
chmod 600 "$runtime_env" 2>/dev/null || true

if [[ -r /etc/skinsyntax/deploy.conf ]]; then
    [[ $(stat -c '%u:%a' /etc/skinsyntax/deploy.conf) =~ ^0:(600|640|644)$ ]] \
        || die '/etc/skinsyntax/deploy.conf must be root-owned and mode 600/640/644'
    # This root-owned file may only add reviewed, non-secret Compose overlays.
    # shellcheck disable=SC1091
    source /etc/skinsyntax/deploy.conf
fi

declare -A image_services=(
    [EDGE_IMAGE]='caddy'
    [PHP_IMAGE]='php-backend'
    [WEB_IMAGE]='nginx'
    [AI_IMAGE]='ai-service search-worker catalog-worker'
    [AI_IDOL_IMAGE]='ai-idol-service ai-idol-worker ai-idol-control-worker ai-idol-broadcast-worker ai-idol-beat'
    [AI_IDOL_AGENT_IMAGE]='ai-idol-agent-service'
    [VOICE_IMAGE]='voice-service'
    [LIVEKIT_IMAGE]='livekit-voice-agent'
)
readonly required_image_keys=(EDGE_IMAGE PHP_IMAGE WEB_IMAGE AI_IMAGE AI_IDOL_IMAGE AI_IDOL_AGENT_IMAGE VOICE_IMAGE LIVEKIT_IMAGE)

readonly compose_bundle_files=(
    docker-compose.yml docker-compose.prod.yml docker-compose.web.prod.yml
    docker-compose.cache.prod.yml docker-compose.logging.prod.yml
    docker-compose.auth.prod.yml docker-compose.agent.prod.yml docker-compose.voice.prod.yml
)

set_compose_base() {
    local directory=$1 extra file
    [[ $directory == /* && -d $directory && ! -L $directory ]] || die "invalid Compose bundle: $directory"
    base_files=(
        "$directory/docker-compose.yml"
        "$directory/docker-compose.prod.yml"
        "$directory/docker-compose.web.prod.yml"
        "$directory/docker-compose.cache.prod.yml"
        "$directory/docker-compose.logging.prod.yml"
    )
    for extra in ${SKINSYNTAX_PRODUCTION_OVERLAYS:-}; do
        [[ $extra =~ ^docker-compose\.(auth|agent|voice)\.prod\.yml$ ]] || die "invalid approved overlay name: $extra"
        base_files+=("$directory/$extra")
    done
    for file in "${base_files[@]}"; do [[ -f $file && ! -L $file ]] || die "missing Compose file: $file"; done
    compose_base=(docker compose --project-directory "$app_dir" --env-file "$runtime_env")
    for file in "${base_files[@]}"; do compose_base+=(-f "$file"); done
}

copy_config_bundle() {
    local source=$1 destination=$2 file
    [[ $source == /* && -d $source && ! -L $source ]] || die "invalid source config bundle: $source"
    [[ $destination == "$state_dir"/* ]] || die 'config destination must stay inside deploy state'
    install -d -m 700 "$destination"
    for file in "${compose_bundle_files[@]}"; do
        [[ -f $source/$file && ! -L $source/$file ]] || die "config bundle is missing $file"
        install -m 600 "$source/$file" "$destination/$file"
    done
}

available_mb() { df -Pm "$app_dir" | awk 'NR==2 {print $4}'; }
assert_disk() {
    local minimum_mb=${1:?disk threshold is required} available
    available=$(available_mb)
    if [[ ! $available =~ ^[0-9]+$ ]]; then
        printf '[deploy] ERROR: could not determine free disk space\n' >&2
        return 1
    fi
    if ((available < minimum_mb)); then
        printf '[deploy] ERROR: only %s MB free; deployment requires %s MB\n' "$available" "$minimum_mb" >&2
        return 1
    fi
    log "disk gate: ${available} MB free (required ${minimum_mb} MB)"
}

running_services() {
    docker ps --filter 'label=com.docker.compose.project=skinsyntax' \
        --format '{{.Label "com.docker.compose.service"}}' | sed '/^$/d' | sort -u
}

assert_container_health() {
    local id name state health restarts service bad=0
    declare -A active=()
    while IFS= read -r id; do
        [[ -n $id ]] || continue
        name=$(docker inspect -f '{{.Name}}' "$id" | sed 's#^/##')
        service=$(docker inspect -f '{{index .Config.Labels "com.docker.compose.service"}}' "$id")
        active[$service]=1
        state=$(docker inspect -f '{{.State.Status}}' "$id")
        health=$(docker inspect -f '{{if .State.Health}}{{.State.Health.Status}}{{else}}none{{end}}' "$id")
        restarts=$(docker inspect -f '{{.RestartCount}}' "$id")
        if [[ $state != running || $health == unhealthy || $health == starting ]]; then
            printf '[deploy] unhealthy baseline: %s state=%s health=%s restarts=%s\n' "$name" "$state" "$health" "$restarts" >&2
            bad=1
        fi
    done < <(docker ps -q --filter 'label=com.docker.compose.project=skinsyntax')
    for service in ${SKINSYNTAX_REQUIRED_SERVICES:-caddy nginx php-backend ai-service chromadb redis neo4j}; do
        if [[ ${active[$service]:-0} != 1 ]]; then
            printf '[deploy] required service is not running: %s\n' "$service" >&2
            bad=1
        fi
    done
    if ((bad != 0)); then
        printf '[deploy] ERROR: production container baseline is not healthy\n' >&2
        return 1
    fi
}

assert_recent_logs() {
    local id name matches bad=0
    while IFS= read -r id; do
        [[ -n $id ]] || continue
        name=$(docker inspect -f '{{.Name}}' "$id" | sed 's#^/##')
        matches=$(docker logs --since 10m "$id" 2>&1 \
            | grep -Eic '(^|[^a-z])(panic|fatal|out of memory|oom-kill|no space left|uncaught exception)([^a-z]|$)' || true)
        if ((matches > 0)); then
            printf '[deploy] recent fatal-pattern count: %s=%s\n' "$name" "$matches" >&2
            bad=1
        fi
    done < <(docker ps -q --filter 'label=com.docker.compose.project=skinsyntax')
    if ((bad != 0)); then
        printf '[deploy] ERROR: recent fatal log patterns require operator review\n' >&2
        return 1
    fi
}

assert_http() {
    local attempt nginx_id
    for attempt in 1 2 3; do
        curl --fail --silent --show-error --location --max-time 30 --output /dev/null "$production_url/" || return 1
        ((attempt == 3)) || sleep 5
    done
    nginx_id=$(docker ps -q --filter 'label=com.docker.compose.project=skinsyntax' \
        --filter 'label=com.docker.compose.service=nginx' | head -n 1)
    [[ -z $nginx_id ]] || docker exec "$nginx_id" wget -qO- http://127.0.0.1/ >/dev/null
}

service_container() {
    docker ps -q --filter 'label=com.docker.compose.project=skinsyntax' \
        --filter "label=com.docker.compose.service=$1" | head -n 1
}

assert_dependencies() {
    local id
    id=$(service_container redis); [[ -n $id ]] || return 1
    [[ $(docker exec "$id" redis-cli ping) == PONG ]] || return 1
    id=$(service_container mongodb); [[ -n $id ]] || return 1
    docker exec "$id" mongosh --quiet localhost:27017/test --eval "quit(db.runCommand('ping').ok === 1 ? 0 : 1)" >/dev/null || return 1
    id=$(service_container chromadb); [[ -n $id ]] || return 1
    docker exec "$id" curl -fsS http://127.0.0.1:8000/api/v1/heartbeat >/dev/null || return 1
    id=$(service_container ai-service); [[ -n $id ]] || return 1
    docker exec "$id" python -c \
        'import json,urllib.request; h=json.load(urllib.request.urlopen("http://127.0.0.1:5001/api/health",timeout=10)); assert h.get("ok") and h.get("documents",0)>0' \
        >/dev/null
}

preflight() {
    assert_disk "$required_free_mb"
    assert_container_health
    assert_recent_logs
    assert_dependencies
    assert_http
    log 'production baseline preflight passed'
}

write_env_value() {
    local file=$1 key=$2 value=$3 tmp
    tmp=$(mktemp "$state_dir/.env.XXXXXXXX")
    awk -F= -v key="$key" '$1 != key {print}' "$file" 2>/dev/null >"$tmp" || true
    printf '%s=%s\n' "$key" "$value" >>"$tmp"
    chmod 600 "$tmp"
    mv -f "$tmp" "$file"
}

validate_release_env() {
    local file=$1 key value
    [[ -f $file && ! -L $file ]] || return 1
    for key in "${required_image_keys[@]}"; do
        value=$(awk -F= -v key="$key" '$1 == key {sub(/^[^=]*=/, ""); print; exit}' "$file")
        [[ -n $value ]] || die "release manifest is missing $key"
        [[ $value =~ ^(ghcr\.io/[a-z0-9._/-]+:sha-[a-f0-9]{40}@sha256:[a-f0-9]{64}|ghcr\.io/[a-z0-9._/-]+:sha-[a-f0-9]{40}|[A-Za-z0-9._/-]+(:[A-Za-z0-9._-]+)?|sha256:[a-f0-9]{64})$ ]] \
            || die "release manifest contains an invalid $key"
    done
}

build_compose_command() {
    local env_file=$1
    dc=("${compose_base[@]}" --env-file "$env_file" -f "$managed_overlay")
}

wait_service() {
    local service=$1 deadline=$((SECONDS + 360)) id state health
    while ((SECONDS < deadline)); do
        id=$("${dc[@]}" ps -q "$service" 2>/dev/null || true)
        if [[ -n $id ]]; then
            state=$(docker inspect -f '{{.State.Status}}' "$id")
            health=$(docker inspect -f '{{if .State.Health}}{{.State.Health.Status}}{{else}}none{{end}}' "$id")
            [[ $state == running && ($health == healthy || $health == none) ]] && return 0
            [[ $state != exited && $state != dead ]] || return 1
        fi
        sleep 5
    done
    return 1
}

apply_services() {
    local -a services=("$@")
    ((${#services[@]})) || return 0
    # Pulls are explicit and disk-gated. Recovery must use retained local images.
    "${dc[@]}" up -d --no-deps --no-build --pull never "${services[@]}" || return 1
    for service in "${services[@]}"; do wait_service "$service" || return 1; done
}

clear_recovery_snapshot() {
    rm -f "$transaction_marker" "$recovery_env" "$recovery_overlay" "$recovery_services"
}

create_recovery_snapshot() {
    local operation=$1 service
    [[ ! -e $transaction_marker ]] || die 'an interrupted deployment requires recovery before a new transaction'
    [[ -f $current_env && -d $current_config ]] \
        || die 'current release state is incomplete; recovery snapshot cannot be created'
    validate_release_env "$current_env"
    install -m 600 "$current_env" "$recovery_env"
    if [[ $(manifest_release "$current_env") == legacy-bootstrap ]]; then
        install -m 600 /dev/null "$recovery_overlay"
    else
        [[ -f $managed_overlay ]] || die 'current image overlay is missing'
        install -m 600 "$managed_overlay" "$recovery_overlay"
    fi
    copy_config_bundle "$current_config" "$recovery_config"
    : >"$recovery_services"
    for service in "${before_running[@]}"; do
        [[ $service =~ ^[a-z0-9][a-z0-9_-]*$ ]] || die "invalid running service name: $service"
        printf '%s\n' "$service" >>"$recovery_services"
    done
    chmod 600 "$recovery_services"
    printf '%s %s\n' "$operation" "${release_sha:-manual}" >"$transaction_marker.tmp"
    chmod 600 "$transaction_marker.tmp"
    mv -f "$transaction_marker.tmp" "$transaction_marker"
}

restore_recovery_snapshot() {
    local -a targets=()
    [[ -f $transaction_marker && -f $recovery_env && -f $recovery_overlay \
        && -f $recovery_services && -d $recovery_config ]] \
        || die 'interrupted deployment snapshot is incomplete; operator action is required'
    validate_release_env "$recovery_env"
    install -m 600 "$recovery_overlay" "$managed_overlay"
    install -m 600 "$recovery_env" "$candidate_env"
    set_compose_base "$recovery_config"
    if [[ $(manifest_release "$recovery_env") == legacy-bootstrap ]]; then
        dc=("${compose_base[@]}")
    else
        build_compose_command "$candidate_env"
    fi
    mapfile -t targets < <(sed '/^$/d' "$recovery_services" | sort -u)
    ((${#targets[@]})) || die 'recovery snapshot has no previously running services'
    log 'restoring the last committed release after an interrupted transaction'
    apply_services "${targets[@]}" || return 1
    assert_container_health || return 1
    assert_dependencies || return 1
    assert_recent_logs || return 1
    assert_http || return 1
    install -m 600 "$recovery_env" "$current_env" || return 1
    copy_config_bundle "$recovery_config" "$current_config" || return 1
    # Promotion may have been interrupted after previous.env was overwritten.
    # Fall back to one internally consistent release rather than mixed state.
    install -m 600 "$recovery_env" "$previous_env" || return 1
    install -m 600 "$recovery_overlay" "$previous_overlay" || return 1
    copy_config_bundle "$recovery_config" "$previous_config" || return 1
    install -m 600 "$recovery_services" "$state_dir/previous-services" || return 1
    rm -f "$candidate_env" "$previous_env.candidate" "$previous_overlay.candidate"
    clear_recovery_snapshot
    log 'interrupted transaction recovered to the last committed release'
}

manifest_release() {
    awk -F= '$1 == "RELEASE_SHA" {print $2; exit}' "$1"
}

services_for_manifest_diff() {
    local left=$1 right=$2 key left_value right_value service
    for key in "${required_image_keys[@]}"; do
        left_value=$(awk -F= -v key="$key" '$1 == key {sub(/^[^=]*=/, ""); print; exit}' "$left")
        right_value=$(awk -F= -v key="$key" '$1 == key {sub(/^[^=]*=/, ""); print; exit}' "$right")
        if [[ $left_value != "$right_value" ]]; then
            for service in ${image_services[$key]}; do printf '%s\n' "$service"; done
        fi
    done
}

cleanup_old_managed_images() {
    local ref key
    declare -A keep=()
    for file in "$current_env" "$previous_env"; do
        [[ -f $file ]] || continue
        for key in "${required_image_keys[@]}"; do
            ref=$(awk -F= -v key="$key" '$1 == key {sub(/^[^=]*=/, ""); print; exit}' "$file")
            if [[ -n $ref ]]; then
                keep[$ref]=1
                keep[${ref%@*}]=1
            fi
        done
    done
    while IFS= read -r ref; do
        [[ $ref == ghcr.io/*/skinsyntax-*:* ]] || continue
        if [[ ${keep[$ref]:-0} != 1 ]]; then
            if docker image rm "$ref" >/dev/null 2>&1; then
                log "removed exact superseded image tag: $ref"
            else
                log "kept image still referenced by Docker: $ref"
            fi
        fi
    done < <(docker image ls --format '{{.Repository}}:{{.Tag}}')
}

rollback_to_previous() {
    local -a services=()
    [[ -f $previous_env ]] || die 'no previous image manifest is available'
    [[ -d $rollback_config_dir ]] || die 'previous Compose release bundle is missing'
    validate_release_env "$previous_env"
    cp -f "$previous_env" "$candidate_env"
    set_compose_base "$rollback_config_dir"
    if [[ $(manifest_release "$previous_env") == legacy-bootstrap ]]; then
        dc=("${compose_base[@]}")
    else
        [[ -f $previous_overlay && ! -L $previous_overlay ]] || die 'previous Compose image overlay is missing'
        cp -f "$managed_overlay" "$state_dir/failed-compose.images.prod.yml" 2>/dev/null || true
        install -m 600 "$previous_overlay" "$managed_overlay"
        build_compose_command "$candidate_env"
    fi
    if [[ -f $state_dir/previous-services ]]; then
        mapfile -t services < <(sed '/^$/d' "$state_dir/previous-services" | sort -u)
    else
        services=("${before_running[@]}")
    fi
    ((${#services[@]})) || die 'rollback has no previously running service set'
    apply_services "${services[@]}"
    assert_container_health
    assert_dependencies
    assert_recent_logs
    assert_http
    cp -f "$current_env" "$state_dir/failed.env" 2>/dev/null || true
    cp -f "$previous_env" "$current_env"
    if [[ $rollback_config_dir != "$current_config" ]]; then
        copy_config_bundle "$current_config" "$state_dir/failed-config"
        copy_config_bundle "$rollback_config_dir" "$current_config"
    fi
    log 'rollback completed; failed manifest retained as .deploy/failed.env'
}

recovered_interruption=0
if [[ -e $transaction_marker ]]; then
    restore_recovery_snapshot
    recovered_interruption=1
fi

if ((rollback_requested)); then
    ((recovered_interruption == 0)) || exit 0
    [[ -z $release_sha && ${#requested_images[@]} -eq 0 && -z $compose_overlay ]] \
        || die '--rollback cannot be combined with release arguments'
    [[ -f $managed_overlay ]] || die 'managed production overlay is missing'
    [[ -d $current_config ]] || die 'current Compose release bundle is missing'
    set_compose_base "$current_config"
    rollback_config_dir=$previous_config
    assert_disk "$operating_reserve_mb"
    mapfile -t before_running < <(running_services)
    create_recovery_snapshot rollback
    trap 'code=$?; trap - ERR INT TERM; set +e; restore_recovery_snapshot; exit "${code:-1}"' ERR
    trap 'trap - ERR INT TERM; set +e; restore_recovery_snapshot; exit 143' INT TERM
    rollback_to_previous
    clear_recovery_snapshot
    trap - ERR INT TERM
    exit 0
fi

[[ -n $compose_dir ]] || compose_dir=$app_dir
set_compose_base "$compose_dir"
rollback_config_dir=$current_config
[[ $release_sha =~ ^[a-f0-9]{40}$ ]] || die '--release-sha must be a full 40-character commit SHA'
[[ -n $compose_overlay && -f $compose_overlay && ! -L $compose_overlay ]] || die '--compose-overlay must be a regular file'
((${#requested_images[@]} > 0 || reconcile_config == 1)) || die 'release has neither images nor configuration changes'

preflight
[[ -f $current_env ]] || die 'initial release blocked: run scripts/bootstrap-production-cicd.sh after reviewing current images'
[[ -d $current_config ]] || die 'initial release blocked: current Compose bundle was not bootstrapped'
validate_release_env "$current_env"
if [[ -n $expected_base_sha ]]; then
    [[ $expected_base_sha =~ ^[a-f0-9]{40}$ && $(manifest_release "$current_env") == "$expected_base_sha" ]] \
        || die 'production baseline differs from the optimized release; rerun with force_rebuild_all=true'
fi
cp -f "$current_env" "$candidate_env"
for key in "${!requested_images[@]}"; do write_env_value "$candidate_env" "$key" "${requested_images[$key]}"; done
write_env_value "$candidate_env" RELEASE_SHA "$release_sha"
validate_release_env "$candidate_env"

mapfile -t before_running < <(running_services)
declare -A was_running=()
for service in "${before_running[@]}"; do was_running[$service]=1; done
create_recovery_snapshot deploy

if [[ -f $managed_overlay ]]; then
    cp -f "$managed_overlay" "$previous_overlay.candidate"
fi
install -m 600 "$compose_overlay" "$managed_overlay.candidate"
mv -f "$managed_overlay.candidate" "$managed_overlay"
build_compose_command "$candidate_env"
if ! "${dc[@]}" config --quiet; then
    if [[ -f $previous_overlay.candidate ]]; then
        mv -f "$previous_overlay.candidate" "$managed_overlay"
    else
        rm -f "$managed_overlay"
    fi
    clear_recovery_snapshot
    die 'candidate Compose configuration is invalid; current containers were not changed'
fi

declare -a changed_services=()
declare -a pull_services=()
for key in "${!requested_images[@]}"; do
    for service in ${image_services[$key]}; do
        if [[ ${was_running[$service]:-0} == 1 ]]; then
            changed_services+=("$service")
            pull_services+=("$service")
        fi
    done
done
((reconcile_config)) && changed_services+=("${before_running[@]}")
mapfile -t changed_services < <(printf '%s\n' "${changed_services[@]}" | sed '/^$/d' | sort -u)
mapfile -t pull_services < <(printf '%s\n' "${pull_services[@]}" | sed '/^$/d' | sort -u)

cp -f "$current_env" "$previous_env.candidate"
rollback_on_error() {
    local code=${1:-1}
    trap - ERR INT TERM
    if ((code != 0)); then
        log 'release failed; restoring the last committed transaction snapshot'
        set +e
        [[ -f $candidate_env ]] && cp -f "$candidate_env" "$state_dir/failed.env"
        restore_recovery_snapshot
        local rollback_code=$?
        set -e
        ((rollback_code == 0)) || log 'automatic rollback failed; operator action is required'
    fi
    exit "$code"
}
trap 'rollback_on_error $?' ERR
trap 'rollback_on_error 143' INT TERM

if ((${#changed_services[@]})); then
    if ((${#pull_services[@]})); then
        log "pulling ${#pull_services[@]} changed running service image(s); EC2 will not build"
        "${dc[@]}" pull "${pull_services[@]}"
    fi
    assert_disk "$operating_reserve_mb"
    log 'reconciling candidate Compose; unchanged services are not recreated'
    apply_services "${changed_services[@]}"
    assert_container_health
    assert_dependencies
    assert_recent_logs
    assert_http
else
    log 'changed image groups are stopped; recording refs without pulling or starting them'
fi

mv -f "$previous_env.candidate" "$previous_env"
if [[ -f $previous_overlay.candidate ]]; then
    mv -f "$previous_overlay.candidate" "$previous_overlay"
fi
install -m 600 "$candidate_env" "$current_env"
copy_config_bundle "$current_config" "$previous_config"
install -m 600 "$recovery_services" "$state_dir/previous-services"
copy_config_bundle "$compose_dir" "$current_config"
rm -f "$candidate_env"
clear_recovery_snapshot
trap - ERR INT TERM
cleanup_old_managed_images
log "release $release_sha passed health and HTTPS checks"
log 'current and previous image manifests are retained; no volume or database was modified'
