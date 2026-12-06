#!/usr/bin/env bash
# Deploy pre-built GHCR images without rebuilding on EC2 or touching persistent data.
set -Eeuo pipefail

release_sha=
expected_base_sha=
expected_registry_visibility=
app_dir=${SKINSYNTAX_APP_DIR:-/home/ubuntu/SkinSyntaxVN---Decoding-Your-Skin-Language}
production_url=${SKINSYNTAX_PRODUCTION_URL:-https://skinsyntaxvn.app}
compose_overlay=
compose_dir=
disk_manifest=
required_free_mb=2048
readonly operating_reserve_mb=2048
readonly deploy_config=${SKINSYNTAX_DEPLOY_CONFIG:-/etc/skinsyntax/deploy.conf}
reconcile_config=0
rollback_requested=0
recover_only=0
umask 077
declare -A requested_images=()

usage() {
    cat <<'EOF'
Usage:
  deploy.sh --release-sha <40-hex> --compose-overlay <file> [options]
  deploy.sh --rollback [--app-dir <path>] [--production-url <url>]

Options:
  --image KEY=REFERENCE       Repeat for each changed image group.
  --required-free-mb N       Pre-pull budget: compressed + uncompressed + 2 GiB.
  --expected-registry-visibility public|private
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
        --expected-registry-visibility) (($# >= 2)) || die '--expected-registry-visibility requires a value'; expected_registry_visibility=$2; shift 2 ;;
        --app-dir) (($# >= 2)) || die '--app-dir requires a value'; app_dir=$2; shift 2 ;;
        --compose-dir) (($# >= 2)) || die '--compose-dir requires a value'; compose_dir=$2; shift 2 ;;
        --production-url) (($# >= 2)) || die '--production-url requires a value'; production_url=$2; shift 2 ;;
        --compose-overlay) (($# >= 2)) || die '--compose-overlay requires a value'; compose_overlay=$2; shift 2 ;;
        --required-free-mb) (($# >= 2)) || die '--required-free-mb requires a value'; required_free_mb=$2; shift 2 ;;
        --disk-manifest) (($# >= 2)) || die '--disk-manifest requires a value'; disk_manifest=$2; shift 2 ;;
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
        --recover-only) recover_only=1; shift ;;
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

[[ -r $deploy_config && ! -L $deploy_config ]] || die "$deploy_config is required and must be a regular file"
[[ $(stat -c '%u:%a' "$deploy_config") =~ ^0:(600|640|644)$ ]] \
    || die "$deploy_config must be root-owned and mode 600/640/644"
# Root-owned, reviewed metadata only. Never store tokens or environment values here.
# shellcheck disable=SC1090
SKINSYNTAX_INTERPOLATION_ENV_FILES=()
SKINSYNTAX_INTERPOLATION_ENV_SHA256=()
# shellcheck disable=SC1090
source "$deploy_config"

# Pass reviewed secret inputs to Compose without executing them as shell.
[[ $(declare -p SKINSYNTAX_INTERPOLATION_ENV_FILES) == 'declare -a '* &&
   $(declare -p SKINSYNTAX_INTERPOLATION_ENV_SHA256) == 'declare -a '* ]] \
    || die 'interpolation inputs must be indexed arrays'
[[ ${#SKINSYNTAX_INTERPOLATION_ENV_FILES[@]} -eq ${#SKINSYNTAX_INTERPOLATION_ENV_SHA256[@]} ]] \
    || die 'interpolation file and checksum counts differ'
for index in "${!SKINSYNTAX_INTERPOLATION_ENV_FILES[@]}"; do
    input=${SKINSYNTAX_INTERPOLATION_ENV_FILES[$index]}
    expected=${SKINSYNTAX_INTERPOLATION_ENV_SHA256[$index]}
    [[ $input == /* && -f $input && ! -L $input && $expected =~ ^[a-f0-9]{64}$ ]] \
        || die 'invalid interpolation input'
    [[ $(stat -c '%a' "$input") =~ ^(600|640)$ ]] || die 'interpolation input must have mode 600/640'
    [[ $(sha256sum "$input" | awk '{print $1}') == "$expected" ]] \
        || die 'interpolation input checksum mismatch'
done

[[ ${SKINSYNTAX_COMPOSE_PROJECT:-} == skinsyntax ]] || die 'deploy config must set SKINSYNTAX_COMPOSE_PROJECT=skinsyntax'
[[ ${SKINSYNTAX_GHCR_VISIBILITY:-} =~ ^(public|private)$ ]] \
    || die 'deploy config must set SKINSYNTAX_GHCR_VISIBILITY to public or private'
if [[ -n $expected_registry_visibility ]]; then
    [[ $expected_registry_visibility == "$SKINSYNTAX_GHCR_VISIBILITY" ]] \
        || die 'GitHub Environment GHCR visibility differs from the reviewed host configuration'
fi
declare -p SKINSYNTAX_PRODUCTION_COMPOSE_FILES >/dev/null 2>&1 \
    || die 'deploy config must declare SKINSYNTAX_PRODUCTION_COMPOSE_FILES as an array'
declare -p SKINSYNTAX_EXTERNAL_OVERLAYS >/dev/null 2>&1 \
    || die 'deploy config must declare SKINSYNTAX_EXTERNAL_OVERLAYS as an array'
declare -p SKINSYNTAX_EXTERNAL_OVERLAY_SHA256 >/dev/null 2>&1 \
    || die 'deploy config must declare SKINSYNTAX_EXTERNAL_OVERLAY_SHA256 as an array'
[[ ${#SKINSYNTAX_EXTERNAL_OVERLAYS[@]} -eq ${#SKINSYNTAX_EXTERNAL_OVERLAY_SHA256[@]} ]] \
    || die 'external overlay and checksum arrays must have the same length'

state_dir=${SKINSYNTAX_DEPLOY_STATE_DIR:-/var/lib/skinsyntax-deploy}
[[ $state_dir == /* && -d $state_dir && ! -L $state_dir ]] || die 'bootstrap state directory is missing or unsafe'
if ((recover_only)) && [[ ! -e $state_dir/deploy-in-progress ]]; then exit 0; fi
exec 9>"$state_dir/production.lock"
flock -n 9 || die 'another production deployment is running'

current_env=$state_dir/current.env
previous_env=$state_dir/previous.env
candidate_env=$state_dir/candidate.env
candidate_overlay=$state_dir/candidate-images.yml
managed_overlay=$state_dir/docker-compose.images.prod.yml
previous_overlay=$state_dir/previous-compose.images.prod.yml
current_config=$state_dir/current-config
previous_config=$state_dir/previous-config
recovery_env=$state_dir/recovery.env
recovery_overlay=$state_dir/recovery-compose.images.prod.yml
recovery_config=$state_dir/recovery-config
recovery_previous_config=$state_dir/recovery-previous-config
recovery_services=$state_dir/recovery-services
transaction_marker=$state_dir/deploy-in-progress
runtime_env=$app_dir/.env
[[ -f $runtime_env && ! -L $runtime_env ]] || die 'runtime .env is missing or is a symlink'
if [[ ! -s $state_dir/host-inputs.sha256 ]] || ! sha256sum --status -c "$state_dir/host-inputs.sha256"; then
    die 'bootstrap host input validation failed (deploy.conf, runtime .env, or preserved config changed)'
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
    preserved-mounts.prod.yml
)

set_compose_base() {
    local directory=$1 configured resolved relative index expected actual i
    [[ $directory == /* && -d $directory && ! -L $directory ]] || die "invalid Compose bundle: $directory"
    compose_config_dir=$directory
    base_files=()
    declare -A external_found=()
    for configured in "${SKINSYNTAX_PRODUCTION_COMPOSE_FILES[@]}"; do
        [[ $configured == /* ]] || die "invalid configured Compose file: $configured"
        if [[ $configured == "$app_dir"/* ]]; then
            relative=${configured#"$app_dir"/}
            [[ $relative != */* && $relative =~ ^docker-compose([.][a-z0-9-]+)*[.]ya?ml$ ]] \
                || die "repository Compose entry is not an approved root file: $relative"
            resolved=$directory/$relative
            [[ -f $resolved && ! -L $resolved ]] || die "release bundle is missing $relative"
        else
            resolved=$configured
            [[ -f $resolved && ! -L $resolved ]] || die "external Compose file is missing or unsafe: $resolved"
            index=-1
            for i in "${!SKINSYNTAX_EXTERNAL_OVERLAYS[@]}"; do
                if [[ ${SKINSYNTAX_EXTERNAL_OVERLAYS[$i]} == "$configured" ]]; then index=$i; break; fi
            done
            ((index >= 0)) || die "unapproved external Compose file: $configured"
            expected=${SKINSYNTAX_EXTERNAL_OVERLAY_SHA256[$index]}
            [[ $expected =~ ^[a-f0-9]{64}$ ]] || die "invalid configured checksum for $configured"
            actual=$(sha256sum "$configured" | awk '{print $1}')
            [[ $actual == "$expected" ]] || die "external Compose checksum mismatch: $configured"
            external_found[$configured]=1
        fi
        base_files+=("$resolved")
    done
    for configured in "${SKINSYNTAX_EXTERNAL_OVERLAYS[@]}"; do
        [[ ${external_found[$configured]:-0} == 1 ]] || die "external overlay is not present in the ordered Compose list: $configured"
    done
    ((${#base_files[@]} > 0)) || die 'production Compose file list is empty'
    compose_base=(docker compose --project-name skinsyntax --project-directory "$app_dir" --env-file "$runtime_env" --profile '*')
    for input in "${SKINSYNTAX_INTERPOLATION_ENV_FILES[@]}"; do compose_base+=(--env-file "$input"); done
    for resolved in "${base_files[@]}"; do compose_base+=(-f "$resolved"); done
}

reconcile_targets() {
    local group member service
    for service in "$@"; do
        for group in "${image_services[@]}"; do
            for member in $group; do
                if [[ $member == "$service" ]]; then printf '%s\n' "$service"; break 2; fi
            done
        done
    done
}

copy_config_bundle() {
    local source=$1 destination=$2 file
    [[ $source == /* && -d $source && ! -L $source ]] || die "invalid source config bundle: $source"
    [[ $destination == "$state_dir"/* ]] || die 'config destination must stay inside deploy state'
    install -d -m 700 "$destination"
    for file in "${compose_bundle_files[@]}"; do
        [[ ! -L $source/$file ]] || die "unsafe config bundle file: $file"
        if [[ -f $source/$file ]]; then
            install -m 600 "$source/$file" "$destination/$file"
        else
            rm -f "$destination/$file"
        fi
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

prepare_registry_access() {
    local ref token_parameter username region
    (($#)) || return 0
    DOCKER_CONFIG=$(mktemp -d "$state_dir/.ghcr.XXXXXXXX")
    export DOCKER_CONFIG
    trap 'rm -f "$DOCKER_CONFIG/config.json"; rmdir "$DOCKER_CONFIG"' EXIT
    if [[ $SKINSYNTAX_GHCR_VISIBILITY == private ]]; then
        username=${SKINSYNTAX_GHCR_USERNAME:-}
        token_parameter=${SKINSYNTAX_GHCR_TOKEN_SSM_PARAMETER:-}
        region=${SKINSYNTAX_AWS_REGION:-}
        [[ $username =~ ^[A-Za-z0-9-]+$ ]] || die 'private GHCR requires SKINSYNTAX_GHCR_USERNAME'
        [[ $token_parameter =~ ^/[A-Za-z0-9_.-]+(/[A-Za-z0-9_.-]+)+$ ]] \
            || die 'private GHCR requires an approved SSM token parameter path'
        [[ $region =~ ^[a-z]{2}(-gov)?-[a-z]+-[0-9]+$ ]] || die 'private GHCR requires SKINSYNTAX_AWS_REGION'
        command -v aws >/dev/null || die 'AWS CLI is required for private GHCR authentication'
        aws ssm get-parameter --region "$region" --name "$token_parameter" --with-decryption \
            --query Parameter.Value --output text \
            | docker login ghcr.io --username "$username" --password-stdin >/dev/null
        chmod 600 "$DOCKER_CONFIG/config.json" 2>/dev/null || true
    fi
    for ref in "$@"; do
        docker manifest inspect "${ref/:sha-$release_sha@/@}" >/dev/null \
            || die "GHCR access failed for a digest using configured $SKINSYNTAX_GHCR_VISIBILITY visibility"
    done
    log "GHCR access verified for $# immutable image reference(s)"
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
    [[ -s $state_dir/required-services ]] || die 'bootstrap required-service snapshot is missing'
    while IFS= read -r service; do
        [[ -n $service ]] || continue
        if [[ ${active[$service]:-0} != 1 ]]; then
            printf '[deploy] required service is not running: %s\n' "$service" >&2
            bad=1
        fi
    done <"$state_dir/required-services"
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
    local attempt nginx_id authority host port
    for attempt in 1 2 3; do
        if curl --fail --silent --show-error --location --proto '=https' --proto-redir '=https' --max-time 15 --output /dev/null "$production_url/"; then
            break
        fi
        ((attempt != 3)) || return 1
        sleep 3
    done
    authority=${production_url#https://}
    authority=${authority%%/*}
    host=${authority%%:*}
    port=443
    [[ $authority != *:* ]] || port=${authority##*:}
    curl --fail --silent --show-error --resolve "$host:$port:127.0.0.1" --max-time 15 \
        --output /dev/null "$production_url/" || return 1
    nginx_id=$(docker ps -q --filter 'label=com.docker.compose.project=skinsyntax' \
        --filter 'label=com.docker.compose.service=nginx' | sed -n '1p')
    [[ -n $nginx_id ]] || return 1
    docker exec "$nginx_id" wget -qO- http://127.0.0.1/index.php >/dev/null
}

service_container() {
    docker ps -q --filter 'label=com.docker.compose.project=skinsyntax' \
        --filter "label=com.docker.compose.service=$1" | sed -n '1p'
}

assert_dependencies() {
    local id renderer=${SKINSYNTAX_SYNA_RENDERER_CONTAINER:-skinsyntax-syna-renderer}
    id=$(service_container redis); [[ -n $id ]] || return 1
    [[ $(docker exec "$id" redis-cli ping) == PONG ]] || return 1
    id=$(service_container mongodb); [[ -n $id ]] || return 1
    docker exec "$id" mongosh --quiet localhost:27017/test --eval "quit(db.runCommand('ping').ok === 1 ? 0 : 1)" >/dev/null || return 1
    id=$(service_container chromadb); [[ -n $id ]] || return 1
    docker exec "$id" curl -fsS http://127.0.0.1:8000/api/v1/heartbeat >/dev/null || return 1
    id=$(service_container neo4j); [[ -n $id ]] || return 1
    docker exec "$id" sh -ceu 'cypher-shell -u "${NEO4J_AUTH%%/*}" -p "${NEO4J_AUTH#*/}" "RETURN 1"' >/dev/null 2>&1 || return 1
    id=$(service_container php-backend); [[ -n $id ]] || return 1
    docker exec "$id" php-fpm -t >/dev/null 2>&1 || return 1
    id=$(service_container ai-service); [[ -n $id ]] || return 1
    docker exec "$id" python -c \
        'import json,urllib.request; h=json.load(urllib.request.urlopen("http://127.0.0.1:5001/api/health",timeout=10)); assert h.get("ok") and h.get("documents",0)>0' >/dev/null || return 1
    id=$(service_container search-worker); [[ -n $id ]] || return 1
    docker exec "$id" python -c 'import os,time; assert time.time()-os.path.getmtime("/tmp/search_worker.heartbeat") < 60' || return 1
    id=$(service_container voice-service); [[ -n $id ]] || return 1
    docker exec "$id" curl -fsS http://127.0.0.1:5002/api/health >/dev/null || return 1
    id=$(docker ps -q --filter "name=^/${renderer}$" | sed -n '1p')
    [[ -n $id ]] || { printf '[deploy] independent SYNA renderer is not running\n' >&2; return 1; }
    [[ -z $(docker inspect -f '{{index .Config.Labels "com.docker.compose.project"}}' "$id") ]] \
        || { printf '[deploy] SYNA renderer unexpectedly belongs to Compose\n' >&2; return 1; }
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
    local env_file=$1 overlay=${2:-$managed_overlay}
    local logging_file=$compose_config_dir/docker-compose.logging.prod.yml
    local file has_logging=0
    dc=("${compose_base[@]}" --env-file "$env_file")
    for file in "${compose_base[@]}"; do
        [[ $file != "$logging_file" ]] || has_logging=1
    done
    ((has_logging)) || dc+=(-f "$logging_file")
    dc+=(-f "$overlay")
    [[ ! -f $compose_config_dir/preserved-mounts.prod.yml ]] || \
        dc+=(-f "$compose_config_dir/preserved-mounts.prod.yml")
}

legacy_compose_command() {
    [[ -s $state_dir/legacy-pins.yml ]] || die 'legacy image ID snapshot is missing'
    dc=("${compose_base[@]}" -f "$state_dir/legacy-pins.yml")
    local ref
    while read -r ref; do
        [[ $ref =~ ^sha256:[a-f0-9]{64}$ ]] || die 'invalid legacy rollback image ID'
        docker image inspect "$ref" >/dev/null || die 'legacy rollback image ID is no longer local'
    done < <(sed -n 's/^    image: "\(.*\)"$/\1/p' "$state_dir/legacy-pins.yml")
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
    "${dc[@]}" up -d --no-deps --no-build --pull never "${services[@]}" >/dev/null 2>&1 || {
        log 'Compose recreate failed'
        return 1
    }
    for service in "${services[@]}"; do wait_service "$service" || return 1; done
}

assert_local_images() {
    local images ref
    local -n compose_command=$1
    shift
    (($#)) || return 0
    images=$("${compose_command[@]}" config --images "$@" 2>/dev/null) || return 1
    [[ -n $images ]] || return 1
    while read -r ref; do
        docker image inspect "$ref" >/dev/null 2>&1 || return 1
    done <<<"$images"
}

clear_recovery_snapshot() {
    rm -f "$transaction_marker" "$recovery_env" "$recovery_overlay" "$recovery_services"
}

create_recovery_snapshot() {
    local operation=$1 service
    shift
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
    rm -f "$state_dir/recovery-previous.env"
    if [[ -f $previous_env ]]; then
        install -m 600 "$previous_env" "$state_dir/recovery-previous.env"
        install -m 600 "$previous_overlay" "$state_dir/recovery-previous-images.yml"
        install -m 600 "$state_dir/previous-services" "$state_dir/recovery-previous-services"
        copy_config_bundle "$previous_config" "$recovery_previous_config"
    fi
    : >"$recovery_services"
    for service in "$@"; do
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
        legacy_compose_command
    else
        build_compose_command "$candidate_env"
    fi
    mapfile -t targets < <(sed '/^$/d' "$recovery_services" | sort -u)
    log 'restoring the last committed release after an interrupted transaction'
    mapfile -t targets < <(reconcile_targets "${targets[@]}")
    assert_local_images dc "${targets[@]}" || die 'a recovery image is no longer available locally'
    apply_services "${targets[@]}" || return 1
    assert_container_health || return 1
    assert_dependencies || return 1
    assert_recent_logs || return 1
    assert_http || return 1
    install -m 600 "$recovery_env" "$current_env" || return 1
    copy_config_bundle "$recovery_config" "$current_config" || return 1
    if [[ -f $state_dir/recovery-previous.env ]]; then
        install -m 600 "$state_dir/recovery-previous.env" "$previous_env" || return 1
        install -m 600 "$state_dir/recovery-previous-images.yml" "$previous_overlay" || return 1
        install -m 600 "$state_dir/recovery-previous-services" "$state_dir/previous-services" || return 1
        copy_config_bundle "$recovery_previous_config" "$previous_config" || return 1
    else
        rm -f "$previous_env" "$previous_overlay" "$state_dir/previous-services"
    fi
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

rollback_to_previous() {
    local -a services=()
    [[ -f $previous_env ]] || die 'no previous image manifest is available'
    [[ -d $rollback_config_dir ]] || die 'previous Compose release bundle is missing'
    validate_release_env "$previous_env"
    cp -f "$previous_env" "$candidate_env"
    set_compose_base "$rollback_config_dir"
    if [[ $(manifest_release "$previous_env") == legacy-bootstrap ]]; then
        legacy_compose_command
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
    mapfile -t services < <(reconcile_targets "${services[@]}")
    assert_local_images dc "${services[@]}" || die 'a previous image is no longer available locally'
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
((!recover_only)) || exit 0

if ((rollback_requested)); then
    ((recovered_interruption == 0)) || exit 0
    [[ -z $release_sha && ${#requested_images[@]} -eq 0 && -z $compose_overlay ]] \
        || die '--rollback cannot be combined with release arguments'
    [[ -f $previous_env ]] || die 'no previous release exists'
    [[ -d $current_config ]] || die 'current Compose release bundle is missing'
    set_compose_base "$current_config"
    rollback_config_dir=$previous_config
    assert_disk "$operating_reserve_mb"
    mapfile -t before_running < <(running_services)
    create_recovery_snapshot rollback "${before_running[@]}"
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

[[ -f $current_env ]] || die 'initial release blocked: run scripts/bootstrap-production-cicd.sh after reviewing current images'
[[ -d $current_config ]] || die 'initial release blocked: current Compose bundle was not bootstrapped'
validate_release_env "$current_env"
preflight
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
if [[ $(manifest_release "$current_env") == legacy-bootstrap ]]; then
    ((${#requested_images[@]} == ${#required_image_keys[@]})) || die 'first immutable release requires all eight image groups'
    [[ ${SKINSYNTAX_INITIAL_RELEASE_SHA:-} == "$release_sha" ]] \
        || die 'initial immutable release lacks reviewed production/source equivalence approval for this commit'
fi
install -m 600 "$compose_overlay" "$candidate_overlay"
validator=$(dirname "${BASH_SOURCE[0]}")/validate_production_compose.py
set_compose_base "$current_config"
if [[ $(manifest_release "$current_env") == legacy-bootstrap ]]; then
    legacy_compose_command
else
    build_compose_command "$current_env"
fi
baseline_command=("${dc[@]}")
python3 "$validator" preserve <("${baseline_command[@]}" config --format json 2>/dev/null) \
    "${before_running[@]}" >"$compose_dir/preserved-mounts.prod.yml"
set_compose_base "$compose_dir"
build_compose_command "$candidate_env" "$candidate_overlay"
python3 "$validator" compare <("${baseline_command[@]}" config --format json 2>/dev/null) \
    <("${dc[@]}" config --format json 2>/dev/null) "${before_running[@]}"

declare -a changed_services=()
declare -a pull_services=()
declare -a pull_refs=()
for key in "${!requested_images[@]}"; do
    [[ ${requested_images[$key]} == *":sha-$release_sha@"* ]] || die "image commit mismatch: $key"
    need_image=0
    for service in ${image_services[$key]}; do
        if [[ ${was_running[$service]:-0} == 1 ]]; then
            changed_services+=("$service")
            pull_services+=("$service")
            need_image=1
        fi
    done
    if ((need_image)); then pull_refs+=("${requested_images[$key]}"); fi
done
if ((reconcile_config)); then
    for group in "${image_services[@]}"; do
        read -r -a members <<<"$group"
        for service in "${members[@]}"; do
            [[ ${was_running[$service]:-0} != 1 ]] || changed_services+=("$service")
        done
    done
fi
mapfile -t changed_services < <(printf '%s\n' "${changed_services[@]}" | sed '/^$/d' | sort -u)
mapfile -t pull_services < <(printf '%s\n' "${pull_services[@]}" | sed '/^$/d' | sort -u)
assert_local_images baseline_command "${changed_services[@]}" \
    || die 'local rollback images are missing; containers were left untouched'

if ((${#pull_services[@]})); then
    if [[ -n $disk_manifest ]]; then
        budget=$(python3 "$compose_dir/scripts/release_disk.py" budget "$disk_manifest" "${pull_refs[@]}")
        [[ $budget =~ ^[0-9]+$ && $budget -ge $operating_reserve_mb ]] || die 'invalid measured disk budget'
        assert_disk "$budget"
    elif [[ -n $expected_registry_visibility ]]; then
        die 'release has no measured layer manifest'
    fi
    prepare_registry_access "${pull_refs[@]}"
    log "pulling ${#pull_services[@]} changed running service image(s)"
    "${dc[@]}" pull "${pull_services[@]}" >/dev/null 2>&1 || die 'digest-pinned image pull failed'
    assert_disk "$operating_reserve_mb"
fi
create_recovery_snapshot deploy "${changed_services[@]}"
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
install -m 600 "$recovery_overlay" "$previous_overlay"
install -m 600 "$candidate_overlay" "$managed_overlay"
install -m 600 "$candidate_env" "$current_env"
copy_config_bundle "$current_config" "$previous_config"
printf '%s\n' "${before_running[@]}" >"$state_dir/previous-services"
copy_config_bundle "$compose_dir" "$current_config"
rm -f "$candidate_env"
clear_recovery_snapshot
trap - ERR INT TERM
log "release $release_sha passed health and HTTPS checks"
log 'current and previous image manifests are retained; no image, cache, volume or database was deleted'
