#!/usr/bin/env bash
# Run over SSH from the deployed SkinSyntax checkout. Read-only; no service restarts.
set -uo pipefail
domain=https://skinsyntaxvn.app
failed=0

check() {
    local name=$1
    shift
    if "$@"; then printf 'PASS %s\n' "$name"
    else printf 'FAIL %s\n' "$name"; failed=1
    fi
}

catalog() {
    curl -fsS --max-time 20 "$domain/index.php?r=mobile_api&action=catalog.product&id=3879" |
        python3 -c 'import json,sys; o=json.load(sys.stdin); assert o["ok"] and o["product"]["id"]=="3879" and o["product"]["name"]'
}

guard() {
    local route=$1 status=$2
    test "$(curl -sS --max-time 20 -o /dev/null -w '%{http_code}' "$domain/index.php?r=$route")" = "$status"
}

flag_status() {
    docker exec skinsyntax-php php -r '
        require "/var/www/html/app/config/config.php";
        foreach (["SMTP_HOST", "GOOGLE_OAUTH_CLIENT_ID", "GOOGLE_OAUTH_CLIENT_SECRET", "FACEBOOK_OAUTH_CLIENT_ID", "FACEBOOK_OAUTH_CLIENT_SECRET", "LIVEKIT_URL", "LIVEKIT_API_KEY", "LIVEKIT_API_SECRET"] as $name) {
            $value = defined($name) ? (string)constant($name) : ss_env($name, "");
            $state = $value !== "" ? "configured" : "not configured";
            if ($name === "LIVEKIT_URL" && parse_url($value, PHP_URL_HOST) === "your-livekit-domain.livekit.cloud") {
                $state = "placeholder";
            }
            echo $name, ": ", $state, PHP_EOL;
        }
        echo "SMTP demo: ", getenv("MAIL_DEMO_MODE") === "0" ? "off" : "on or unset", PHP_EOL;
        echo "Agent V2: ", getenv("SYNA_AGENT_V2") === "1" ? "on" : "off", PHP_EOL;
        echo "Agent purchase lock: ", getenv("SYNA_AGENT_PURCHASE_DISABLED") === "1" ? "on" : "off or unset", PHP_EOL;
    '
}

printf '%s\n' 'Disk, memory, load and running containers'
df -h / || failed=1
free -h || failed=1
uptime || failed=1
docker ps --format '{{.Names}} {{.Status}}' || failed=1

check 'DNS' getent ahostsv4 skinsyntaxvn.app
check 'HTTPS homepage' curl -fsS --max-time 20 -o /dev/null "$domain/"
check 'Redis' docker exec skinsyntax-redis redis-cli ping
check 'RAG health and document count' docker exec skinsyntax-ai python -c 'import json,urllib.request; o=json.load(urllib.request.urlopen("http://127.0.0.1:5001/api/health",timeout=10)); assert o["ok"] and o["documents"]>0; print("RAG documents:",o["documents"])'
check 'Atlas catalog through live mobile API' catalog
check 'Customer bearer guard' guard 'mobile_api&action=auth.me' 401
check 'Staff guest redirect' guard staff_dashboard 302
check 'Admin guest redirect' guard admin_dashboard 302
check 'Voice health' docker exec skinsyntax-voice curl -fsS --max-time 8 -o /dev/null http://127.0.0.1:5002/api/health
check 'PHP settings presence (not provider readiness)' flag_status

if docker ps --format '{{.Names}}' | grep -qx skinsyntax-ai-idol; then
    check 'AI Idol process health only' docker exec skinsyntax-ai-idol curl -fsS --max-time 8 -o /dev/null http://127.0.0.1:5003/api/health
else
    printf '%s\n' 'NOT TESTED AI Idol container is not running'
fi

if docker ps --format '{{.Names}}' | grep -qx skinsyntax-syna-renderer; then
    check 'CPU renderer health only' docker exec skinsyntax-syna-renderer node -e 'fetch("http://127.0.0.1:7862/health").then(async r => { if (!r.ok || !(await r.json()).ok) process.exitCode=1; }).catch(() => { process.exitCode=1; });'
else
    printf '%s\n' 'NOT TESTED CPU renderer container is not running'
fi

printf '%s\n' 'MANUAL: OTP delivery and entry, OAuth, demo identities, provider/tool SSE, Recommendation quality, player/studio and AI Idol campaign, sandbox checkout, and payment. A green preflight does not validate these workflows.'
exit "$failed"
