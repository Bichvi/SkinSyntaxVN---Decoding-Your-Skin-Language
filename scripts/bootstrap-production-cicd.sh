#!/usr/bin/env bash
# One-time, operator-reviewed initialization for immutable production releases.
set -euo pipefail

app_dir=${SKINSYNTAX_APP_DIR:-/home/ubuntu/SkinSyntaxVN---Decoding-Your-Skin-Language}
state_dir=$app_dir/.deploy
[[ $app_dir == /* && -d $app_dir && ! -L $app_dir ]] || { echo 'Invalid app directory' >&2; exit 1; }
[[ -f $app_dir/.env && ! -L $app_dir/.env ]] || { echo 'Runtime .env is missing or unsafe' >&2; exit 1; }
install -d -m 700 "$state_dir"

declare -A service_keys=(
    [EDGE_IMAGE]=caddy [PHP_IMAGE]=php-backend [WEB_IMAGE]=nginx [AI_IMAGE]=ai-service
    [AI_IDOL_IMAGE]=ai-idol-service [AI_IDOL_AGENT_IMAGE]=ai-idol-agent-service
    [VOICE_IMAGE]=voice-service [LIVEKIT_IMAGE]=livekit-voice-agent
)
manifest=$state_dir/current.env
[[ ! -e $manifest ]] || { echo "$manifest already exists; refusing to overwrite" >&2; exit 1; }
tmp=$(mktemp "$state_dir/.bootstrap.XXXXXXXX")
trap 'rm -f "$tmp"' EXIT
chmod 600 "$tmp"

for key in EDGE_IMAGE PHP_IMAGE WEB_IMAGE AI_IMAGE AI_IDOL_IMAGE AI_IDOL_AGENT_IMAGE VOICE_IMAGE LIVEKIT_IMAGE; do
    service=${service_keys[$key]}
    cid=$(docker ps -q --filter 'label=com.docker.compose.project=skinsyntax' \
        --filter "label=com.docker.compose.service=$service" | head -n 1)
    if [[ -n $cid ]]; then
        ref=$(docker inspect -f '{{.Config.Image}}' "$cid")
    else
        variable="SKINSYNTAX_BOOTSTRAP_$key"
        ref=${!variable:-}
    fi
    [[ $ref =~ ^(ghcr\.io/[a-z0-9._/-]+:sha-[a-f0-9]{40}|[A-Za-z0-9._/-]+(:[A-Za-z0-9._-]+)?|sha256:[a-f0-9]{64})$ ]] \
        || { echo "Missing safe current/fallback image for $key ($service)" >&2; exit 1; }
    printf '%s=%s\n' "$key" "$ref" >>"$tmp"
done
printf 'RELEASE_SHA=legacy-bootstrap\n' >>"$tmp"
config_dir=$state_dir/current-config
install -d -m 700 "$config_dir"
for file in \
    docker-compose.yml docker-compose.prod.yml docker-compose.web.prod.yml \
    docker-compose.cache.prod.yml docker-compose.logging.prod.yml \
    docker-compose.auth.prod.yml docker-compose.agent.prod.yml docker-compose.voice.prod.yml; do
    [[ -f $app_dir/$file && ! -L $app_dir/$file ]] \
        || { echo "Missing production config file: $file" >&2; exit 1; }
    install -m 600 "$app_dir/$file" "$config_dir/$file"
done
mv -f "$tmp" "$manifest"
cp -f "$manifest" "$state_dir/previous.env"
trap - EXIT
echo "Initialized $manifest without restarting containers or touching volumes."
echo 'Review both manifests and run the production preflight before enabling GitHub deployment.'
