#!/usr/bin/env bash
# Invoked on the GitHub runner after the production Environment and OIDC gates.
set -euo pipefail
[[ $PRODUCTION_APP_DIR =~ ^/[a-zA-Z0-9._/-]+$ &&
   $PRODUCTION_URL =~ ^https://[a-zA-Z0-9.-]+(:[0-9]+)?$ &&
   $GITHUB_REPOSITORY =~ ^[a-zA-Z0-9._-]+/[a-zA-Z0-9._-]+$ &&
   $GITHUB_SHA =~ ^[a-f0-9]{40}$ &&
   $GITHUB_RUN_ID =~ ^[0-9]+$ && $GITHUB_RUN_ATTEMPT =~ ^[0-9]+$ ]]
declare -A keys=(
    [edge]=EDGE_IMAGE [php]=PHP_IMAGE [web]=WEB_IMAGE [ai]=AI_IMAGE
    [ai-idol]=AI_IDOL_IMAGE [ai-idol-agent]=AI_IDOL_AGENT_IMAGE
    [voice]=VOICE_IMAGE [livekit-agent]=LIVEKIT_IMAGE
)
args=(--release-sha "$GITHUB_SHA" --app-dir "$PRODUCTION_APP_DIR" --production-url "$PRODUCTION_URL")
args+=(--expected-registry-visibility "$GHCR_VISIBILITY")
[[ -z $EXPECTED_BASE ]] || args+=(--expected-base-sha "$EXPECTED_BASE")
read -r -a mappings <<<"$IMAGE_REFS"
for item in "${mappings[@]}"; do
    args+=(--image "${keys[${item%%=*}]}=${item#*=}")
done
[[ $RECONCILE_CONFIG != true ]] || args+=(--reconcile-config)
if [[ $HAS_IMAGES == true ]]; then
    [[ -n $IMAGE_REFS && $DISK_MANIFEST =~ ^[a-zA-Z0-9+/]+=*$ ]]
fi

files=(docker-compose.yml docker-compose.prod.yml docker-compose.web.prod.yml
       docker-compose.cache.prod.yml docker-compose.logging.prod.yml docker-compose.auth.prod.yml
       docker-compose.agent.prod.yml docker-compose.voice.prod.yml docker-compose.images.prod.yml
       scripts/deploy.sh scripts/release_disk.py scripts/validate_production_compose.py)
payload=$(sha256sum "${files[@]}" | base64 -w0)
unit="skinsyntax-release-$GITHUB_RUN_ID-$GITHUB_RUN_ATTEMPT"
printf -v quoted_args ' %q' "${args[@]}"
# The transient host service is independent of the SSM client. Its ExecStopPost
# runs recovery if the deploy process could not complete its own rollback.
remote=$(cat <<EOF
set -euo pipefail
umask 077
stage=\$(mktemp -d /run/skinsyntax-release.XXXXXXXX)
base='https://raw.githubusercontent.com/$GITHUB_REPOSITORY/$GITHUB_SHA'
mkdir -p "\$stage/scripts"
for file in ${files[*]}; do
    curl --proto '=https' -fsSLo "\$stage/\$file" --max-time 30 "\$base/\$file"
done
printf '%s' '$payload' | base64 -d > "\$stage/release.sha256"
(cd "\$stage" && sha256sum --status -c release.sha256)
printf '%s' '$DISK_MANIFEST' | base64 -d > "\$stage/layers.json.gz"
systemd-run --quiet --wait --collect --unit='$unit' \\
    --property=Type=exec --property=RuntimeMaxSec=1500 --property=TimeoutStopSec=360 \\
    --property="ExecStopPost=/bin/bash \${stage}/scripts/deploy.sh --recover-only --app-dir $PRODUCTION_APP_DIR --production-url $PRODUCTION_URL" \\
    /bin/bash "\$stage/scripts/deploy.sh" --compose-dir "\$stage" \\
    --compose-overlay "\$stage/docker-compose.images.prod.yml" \\
    --disk-manifest "\$stage/layers.json.gz"$quoted_args
EOF
)
remote_payload=$(printf '%s' "$remote" | base64 -w0)
printf -v remote_command "printf '%%s' '%s' | base64 -d | bash" "$remote_payload"
parameters=$(mktemp)
trap 'rm -f "$parameters"' EXIT
jq -n --arg command "$remote_command" '{commands:[$command],executionTimeout:["2000"]}' >"$parameters"
command_id=$(aws ssm send-command \
    --instance-ids "$EC2_INSTANCE_ID" \
    --document-name AWS-RunShellScript \
    --timeout-seconds 60 \
    --comment "SkinSyntax production $GITHUB_SHA" \
    --parameters "file://$parameters" \
    --query 'Command.CommandId' --output text)
echo "SSM command: $command_id | EC2 unit: $unit"
deadline=$((SECONDS + 2080))
status=Pending
while ((SECONDS < deadline)); do
    status=$(aws ssm get-command-invocation --command-id "$command_id" --instance-id "$EC2_INSTANCE_ID" \
        --query Status --output text 2>/dev/null || printf Pending)
    case "$status" in
        Success) exit 0 ;;
        Cancelled|Failed|TimedOut) break ;;
    esac
    sleep 10
done
echo "::error::SSM status $status. Inspect the EC2 unit and rollback journal before retrying."
exit 1
