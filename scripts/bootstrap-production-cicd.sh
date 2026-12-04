#!/usr/bin/env bash
# One-time, fail-closed inventory and initialization for immutable releases.
# This script never pulls, builds, starts, stops, or recreates a container.
set -Eeuo pipefail
umask 077

app_dir=${SKINSYNTAX_APP_DIR:-/home/ubuntu/SkinSyntaxVN---Decoding-Your-Skin-Language}
config_file=${SKINSYNTAX_DEPLOY_CONFIG:-/etc/skinsyntax/deploy.conf}
state_dir=${SKINSYNTAX_DEPLOY_STATE_DIR:-/var/lib/skinsyntax-deploy}
audit_only=0
[[ ${1:-} != --audit-only ]] || { audit_only=1; shift; }
(($# == 0)) || { echo 'Usage: bootstrap-production-cicd.sh [--audit-only]' >&2; exit 2; }

die() { printf '[bootstrap] ERROR: %s\n' "$*" >&2; exit 1; }
log() { printf '[bootstrap] %s\n' "$*"; }
require() { command -v "$1" >/dev/null || die "$1 is required"; }
emit_audit() {
    printf 'timestamp=%s\nhead=%s\ntracked_changes=%s\nuntracked_changes=%s\ncompose_containers=%s\nrenderer=%s\n' \
        "$(date -u +%FT%TZ)" "$actual_head" "$tracked_count" "$untracked_count" "$compose_count" "$renderer"
    printf '\n[disk]\n'
    df -h "$app_dir"
    printf '\n[docker-system-df]\n'
    docker system df
    printf '\n[containers]\n'
    docker ps --format '{{.Names}}\t{{.Image}}\t{{.Status}}'
    printf '\n[compose-mounts]\n'
    for id in $compose_ids; do
        docker inspect -f '{{.Name}}{{range .Mounts}}\t{{.Type}}:{{.Source}}->{{.Destination}}{{end}}' "$id"
    done
    printf '\n[volumes]\n'
    docker volume ls --format '{{.Name}}'
    printf '\n[compose-files]\n'
    for path in "${SKINSYNTAX_PRODUCTION_COMPOSE_FILES[@]}"; do
        printf '%s  %s\n' "$(sha256sum "$path" | awk '{print $1}')" "$path"
    done
}

for command in docker git sha256sum stat df awk sed sort; do require "$command"; done
[[ $app_dir == /* && -d $app_dir && ! -L $app_dir ]] || die 'invalid application directory'
[[ -f $app_dir/.env && ! -L $app_dir/.env ]] || die 'runtime .env is missing or unsafe'
[[ -r $config_file && ! -L $config_file ]] || die "$config_file is required"
[[ $(stat -c '%u:%a' "$config_file") =~ ^0:(600|640|644)$ ]] \
    || die "$config_file must be root-owned and mode 600/640/644"
# shellcheck disable=SC1090
SKINSYNTAX_INTERPOLATION_ENV_FILES=()
SKINSYNTAX_INTERPOLATION_ENV_SHA256=()
SKINSYNTAX_BOOTSTRAP_NEW_OVERLAYS=()
# shellcheck disable=SC1090
source "$config_file"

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

[[ ${SKINSYNTAX_COMPOSE_PROJECT:-} == skinsyntax ]] || die 'SKINSYNTAX_COMPOSE_PROJECT must be skinsyntax'
[[ ${SKINSYNTAX_EXPECTED_HEAD:-} =~ ^[a-f0-9]{40}$ ]] || die 'SKINSYNTAX_EXPECTED_HEAD must be a full commit SHA'
[[ ${SKINSYNTAX_EXPECTED_TRACKED_CHANGES:-} =~ ^[0-9]+$ ]] || die 'expected tracked-change count is required'
[[ ${SKINSYNTAX_EXPECTED_UNTRACKED_CHANGES:-} =~ ^[0-9]+$ ]] || die 'expected untracked-change count is required'
[[ ${SKINSYNTAX_EXPECTED_COMPOSE_CONTAINERS:-} =~ ^[0-9]+$ ]] || die 'expected Compose container count is required'
[[ ${SKINSYNTAX_GHCR_VISIBILITY:-} =~ ^(public|private)$ ]] || die 'GHCR visibility must be public or private'
for name in SKINSYNTAX_PRODUCTION_COMPOSE_FILES SKINSYNTAX_EXTERNAL_OVERLAYS SKINSYNTAX_EXTERNAL_OVERLAY_SHA256 SKINSYNTAX_BOOTSTRAP_NEW_OVERLAYS; do
    declaration=$(declare -p "$name" 2>/dev/null || true)
    [[ $declaration == 'declare -a '* ]] || die "$name must be an indexed array"
done
[[ ${#SKINSYNTAX_EXTERNAL_OVERLAYS[@]} -eq ${#SKINSYNTAX_EXTERNAL_OVERLAY_SHA256[@]} ]] \
    || die 'external overlay and checksum arrays have different lengths'

cd "$app_dir"
git_checkout=(git -c "safe.directory=$app_dir" --no-optional-locks)
actual_head=$("${git_checkout[@]}" rev-parse HEAD)
[[ $("${git_checkout[@]}" symbolic-ref --short HEAD) == main ]] || die 'production checkout is not on main'
tracked_count=$("${git_checkout[@]}" status --porcelain=v1 --untracked-files=no | awk 'END {print NR+0}')
untracked_count=$("${git_checkout[@]}" status --porcelain=v1 --untracked-files=normal | awk '$1 == "??" {count++} END {print count+0}')
[[ $actual_head == "$SKINSYNTAX_EXPECTED_HEAD" ]] || die "HEAD mismatch: expected $SKINSYNTAX_EXPECTED_HEAD, got $actual_head"
[[ $tracked_count == "$SKINSYNTAX_EXPECTED_TRACKED_CHANGES" ]] \
    || die "tracked-change count mismatch: expected $SKINSYNTAX_EXPECTED_TRACKED_CHANGES, got $tracked_count"
[[ $untracked_count == "$SKINSYNTAX_EXPECTED_UNTRACKED_CHANGES" ]] \
    || die "untracked-change count mismatch: expected $SKINSYNTAX_EXPECTED_UNTRACKED_CHANGES, got $untracked_count"

declare -A external_seen=()
for index in "${!SKINSYNTAX_EXTERNAL_OVERLAYS[@]}"; do
    path=${SKINSYNTAX_EXTERNAL_OVERLAYS[$index]}
    expected=${SKINSYNTAX_EXTERNAL_OVERLAY_SHA256[$index]}
    [[ $path == /* && -f $path && ! -L $path ]] || die "external overlay is missing or unsafe: $path"
    [[ $path != "$app_dir"/* ]] || die "external overlay unexpectedly resides in the repository: $path"
    [[ $expected =~ ^[a-f0-9]{64}$ ]] || die "invalid checksum configured for $path"
    actual=$(sha256sum "$path" | awk '{print $1}')
    [[ $actual == "$expected" ]] || die "checksum mismatch for $path"
    [[ ${external_seen[$path]:-0} == 0 ]] || die "duplicate external overlay: $path"
    external_seen[$path]=1
done
declare -A new_overlay_seen=()
for path in "${SKINSYNTAX_BOOTSTRAP_NEW_OVERLAYS[@]}"; do
    [[ ${external_seen[$path]:-0} == 1 ]] || die 'new bootstrap overlay must be external and checksum-approved'
    [[ ${new_overlay_seen[$path]:-0} == 0 ]] || die 'duplicate new bootstrap overlay'
    new_overlay_seen[$path]=1
done

compose_ids=$(docker ps -q --filter 'label=com.docker.compose.project=skinsyntax')
compose_count=$(sed '/^$/d' <<<"$compose_ids" | awk 'END {print NR+0}')
[[ $compose_count == "$SKINSYNTAX_EXPECTED_COMPOSE_CONTAINERS" ]] \
    || die "running Compose container count mismatch: expected $SKINSYNTAX_EXPECTED_COMPOSE_CONTAINERS, got $compose_count"
[[ -n $compose_ids ]] || die 'no running skinsyntax Compose container was found'
declare -A configured_order=() observed_files=()
for index in "${!SKINSYNTAX_PRODUCTION_COMPOSE_FILES[@]}"; do
    path=${SKINSYNTAX_PRODUCTION_COMPOSE_FILES[$index]}
    [[ -n $path && ${configured_order[$path]:-0} == 0 ]] || die 'empty or duplicate configured Compose path'
    configured_order[$path]=$((index + 1))
done
for id in $compose_ids; do
    [[ $(docker inspect -f '{{index .Config.Labels "com.docker.compose.project.working_dir"}}' "$id") == "$app_dir" ]] \
        || die 'running Compose project directory differs from the audited application directory'
    label=$(docker inspect -f '{{index .Config.Labels "com.docker.compose.project.config_files"}}' "$id")
    [[ -n $label ]] || die 'running container is missing the Compose file order label'
    IFS=',' read -r -a observed <<<"$label"
    previous_index=0
    for path in "${observed[@]}"; do
        index=${configured_order[$path]:-0}
        # A historical path is acceptable only if the full service hash below
        # still matches the reviewed configuration.
        ((index > 0)) || continue
        ((index > previous_index)) || die "configured Compose order conflicts with a running container: $path"
        previous_index=$index
        observed_files[$path]=1
    done
done
for path in "${!configured_order[@]}"; do
    [[ ${observed_files[$path]:-0} == 1 || ${new_overlay_seen[$path]:-0} == 1 ]] \
        || die "configured Compose file does not appear on a running container: $path"
done
compose=(docker compose --project-name skinsyntax --project-directory "$app_dir" --env-file "$app_dir/.env" --profile '*')
for input in "${SKINSYNTAX_INTERPOLATION_ENV_FILES[@]}"; do compose+=(--env-file "$input"); done
for path in "${SKINSYNTAX_PRODUCTION_COMPOSE_FILES[@]}"; do
    [[ $path == /* && -f $path && ! -L $path ]] || die "configured Compose file is missing or unsafe: $path"
    if [[ $path != "$app_dir"/* ]]; then
        [[ ${external_seen[$path]:-0} == 1 ]] || die "unapproved external Compose file in active list: $path"
    fi
    compose+=(-f "$path")
done
for path in "${SKINSYNTAX_EXTERNAL_OVERLAYS[@]}"; do
    found=0
    for configured in "${SKINSYNTAX_PRODUCTION_COMPOSE_FILES[@]}"; do [[ $configured != "$path" ]] || found=1; done
    ((found == 1)) || die "approved external overlay is not active: $path"
done

# Compose 2.40 config --hash intentionally skips service env_file resolution.
# Hash the canonical, fully resolved model instead, matching create/up. Compose
# already escapes literal dollars in this model; pass it through unchanged.
# Keep secret-bearing JSON on the pipe, never in audit output or a disk file.
hashes=$("${compose[@]}" config --format json 2>/dev/null | \
    docker compose --project-name skinsyntax --project-directory "$app_dir" \
        --profile '*' -f - config --hash '*' 2>/dev/null) \
    || die 'audited Compose stack does not resolve'
legacy_pins='services:'
for id in $compose_ids; do
    meta=$(docker inspect -f '{{index .Config.Labels "com.docker.compose.service"}} {{index .Config.Labels "com.docker.compose.config-hash"}} {{.Image}}' "$id")
    read -r service config_hash image_id <<<"$meta"
    [[ $service =~ ^[a-z0-9][a-z0-9_-]*$ && $config_hash =~ ^[a-f0-9]{64}$ && $image_id =~ ^sha256:[a-f0-9]{64}$ ]] \
        || die 'active container is missing service, config hash or image ID'
    grep -Fxq "$service $config_hash" <<<"$hashes" || die "legacy configuration differs from live service $service"
    docker image inspect "$image_id" >/dev/null || die "legacy image unavailable for $service"
    printf -v legacy_pins '%s\n  %s:\n    image: "%s"\n' "$legacy_pins" "$service" "$image_id"
done

renderer=${SKINSYNTAX_SYNA_RENDERER_CONTAINER:-skinsyntax-syna-renderer}
renderer_id=$(docker ps -q --filter "name=^/${renderer}$" | sed -n '1p')
[[ -n $renderer_id ]] || die "independent renderer is not running: $renderer"
[[ -z $(docker inspect -f '{{index .Config.Labels "com.docker.compose.project"}}' "$renderer_id") ]] \
    || die 'SYNA renderer must remain outside the Compose project'

mapfile -t running_services < <(docker ps --filter 'label=com.docker.compose.project=skinsyntax' \
    --format '{{.Label "com.docker.compose.service"}}' | sed '/^$/d' | sort -u)
for required in caddy nginx php-backend ai-service search-worker voice-service redis mongodb chromadb neo4j; do
    printf '%s\n' "${running_services[@]}" | grep -Fxq "$required" || die "required production service is not running: $required"
done

log "audit matched: HEAD=$actual_head tracked=$tracked_count untracked=$untracked_count compose=$compose_count renderer=$renderer"
log "disk: $(df -Pm "$app_dir" | awk 'NR==2 {print $2 "MB total, " $4 "MB free"}')"
for index in "${!SKINSYNTAX_EXTERNAL_OVERLAYS[@]}"; do
    log "overlay sha256=${SKINSYNTAX_EXTERNAL_OVERLAY_SHA256[$index]} path=${SKINSYNTAX_EXTERNAL_OVERLAYS[$index]}"
done
if ((audit_only)); then
    emit_audit
    log 'audit-only completed; no files or containers were changed'
    exit 0
fi

[[ ! -e $state_dir && ! -L $state_dir ]] || die "$state_dir already exists; refusing to overwrite production release state"
[[ $state_dir == /* && -d ${state_dir%/*} ]] || die 'invalid bootstrap state path'
stage=$(mktemp -d "${state_dir}.bootstrap.XXXXXXXX")
install -d -m 700 "$stage/current-config"

declare -A service_keys=(
    [EDGE_IMAGE]=caddy [PHP_IMAGE]=php-backend [WEB_IMAGE]=nginx [AI_IMAGE]=ai-service
    [AI_IDOL_IMAGE]=ai-idol-service [AI_IDOL_AGENT_IMAGE]=ai-idol-agent-service
    [VOICE_IMAGE]=voice-service [LIVEKIT_IMAGE]=livekit-voice-agent
)
manifest_tmp=$stage/current.env
audit_tmp=$stage/bootstrap-audit.txt
for key in EDGE_IMAGE PHP_IMAGE WEB_IMAGE AI_IMAGE AI_IDOL_IMAGE AI_IDOL_AGENT_IMAGE VOICE_IMAGE LIVEKIT_IMAGE; do
    service=${service_keys[$key]}
    cid=$(docker ps -q --filter 'label=com.docker.compose.project=skinsyntax' \
        --filter "label=com.docker.compose.service=$service" | sed -n '1p')
    if [[ -n $cid ]]; then ref=$(docker inspect -f '{{.Image}}' "$cid"); else ref=skinsyntax-absent:legacy; fi
    [[ $ref =~ ^(ghcr\.io/[a-z0-9._/-]+:sha-[a-f0-9]{40}(@sha256:[a-f0-9]{64})?|[A-Za-z0-9._/-]+(:[A-Za-z0-9._-]+)?|sha256:[a-f0-9]{64})$ ]] \
        || die "missing safe current/fallback image for $key ($service)"
    printf '%s=%s\n' "$key" "$ref" >>"$manifest_tmp"
done
printf 'RELEASE_SHA=legacy-bootstrap\n' >>"$manifest_tmp"

for file in "${SKINSYNTAX_PRODUCTION_COMPOSE_FILES[@]}"; do
    [[ $file == "$app_dir"/* ]] || continue
    relative=${file#"$app_dir"/}
    [[ $relative =~ ^docker-compose([.][a-z0-9-]+)*[.]yml$ ]] || die "unsupported repository Compose file: $relative"
    install -m 600 "$file" "$stage/current-config/$relative"
done
emit_audit >"$audit_tmp"
printf '%s\n' "${running_services[@]}" >"$stage/required-services"
printf '%s\n' "$legacy_pins" >"$stage/legacy-pins.yml"
sha256sum "$config_file" "$app_dir/.env" >"$stage/host-inputs.sha256"
for input in "${SKINSYNTAX_INTERPOLATION_ENV_FILES[@]}"; do
    sha256sum "$input" >>"$stage/host-inputs.sha256"
done
mv -T --no-clobber "$stage" "$state_dir"
[[ ! -e $stage ]] || die 'another bootstrap initialized the state directory'
log 'bootstrap state initialized without pulling images, restarting containers, or touching volumes'
log 'review .deploy/bootstrap-audit.txt, current.env, required-services, and rollback prerequisites before enabling deployment'
