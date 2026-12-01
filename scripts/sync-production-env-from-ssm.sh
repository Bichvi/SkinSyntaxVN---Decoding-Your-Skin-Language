#!/usr/bin/env bash
# Explicit operator action: atomically render production .env from SecureStrings.
set -euo pipefail
umask 077

app_dir=${SKINSYNTAX_APP_DIR:-/home/ubuntu/SkinSyntaxVN---Decoding-Your-Skin-Language}
parameter_path=${SKINSYNTAX_SSM_ENV_PATH:-/skinsyntax/production/env}
region=${AWS_REGION:?Set AWS_REGION}
[[ $app_dir == /* && -d $app_dir && ! -L $app_dir ]] || { echo 'Invalid application directory' >&2; exit 1; }
[[ $parameter_path =~ ^/[A-Za-z0-9_.-]+(/[A-Za-z0-9_.-]+)+$ ]] || { echo 'Invalid SSM parameter path' >&2; exit 1; }
command -v aws >/dev/null || { echo 'AWS CLI is required' >&2; exit 1; }
command -v python3 >/dev/null || { echo 'python3 is required' >&2; exit 1; }

payload=$(mktemp /tmp/skinsyntax-ssm-env.XXXXXXXX.json)
trap 'rm -f "$payload"' EXIT
aws ssm get-parameters-by-path \
    --region "$region" \
    --path "$parameter_path" \
    --recursive \
    --with-decryption \
    --output json >"$payload"
python3 "$app_dir/scripts/render_ssm_env.py" "$payload" "$app_dir/.env" "$parameter_path"
