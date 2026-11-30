#!/usr/bin/env bash
set -euo pipefail

# Read-only production inspection for SkinSyntax review-pilot preflight.
# Run on the VPS from the application directory. It never writes application data.
APP_DIR="${SKINSYNTAX_APP_DIR:-$HOME/SkinSyntaxVN---Decoding-Your-Skin-Language}"
cd "$APP_DIR"
printf '%s\n' '== identity =='
printf 'host=%s\n' "$(hostname -f 2>/dev/null || hostname)"
printf 'utc=%s\n' "$(date -u +%Y-%m-%dT%H:%M:%SZ)"
printf 'app_dir=%s\n' "$APP_DIR"
printf 'git_branch=%s\n' "$(git branch --show-current 2>/dev/null || printf unknown)"
printf 'git_head=%s\n' "$(git rev-parse HEAD 2>/dev/null || printf unknown)"
printf 'git_dirty_entries=%s\n' "$(git status --porcelain=v1 -uall 2>/dev/null | wc -l | tr -d ' ')"

printf '%s\n' '== containers =='
docker compose ps --format '{{.Service}} {{.State}} {{.Image}}' 2>/dev/null || true
for service in php-backend nginx ai-service; do
  cid="$(docker compose ps -q "$service" 2>/dev/null | head -n1 || true)"
  if [ -z "$cid" ]; then
    printf '%s=ABSENT\n' "$service"
    continue
  fi
  printf '%s_container=%s\n' "$service" "$cid"
  printf '%s_image=%s\n' "$service" "$(docker inspect -f '{{.Image}}' "$cid")"
  printf '%s_status=%s\n' "$service" "$(docker inspect -f '{{.State.Status}}' "$cid")"
  printf '%s_restarts=%s\n' "$service" "$(docker inspect -f '{{.RestartCount}}' "$cid")"
  printf '%s_mount_count=%s\n' "$service" "$(docker inspect -f '{{len .Mounts}}' "$cid")"
done

printf '%s\n' '== runtime =='
php_version="$(docker compose exec -T php-backend php -v 2>/dev/null | head -n1 || true)"
php_mongodb="$(docker compose exec -T php-backend php -m 2>/dev/null | awk 'tolower($0)=="mongodb"{print "ON"}' | head -n1 || true)"
composer_version="$(docker compose exec -T php-backend composer --version 2>/dev/null | head -n1 || true)"
printf 'php=%s\n' "${php_version:-UNAVAILABLE}"
printf 'php_mongodb_extension=%s\n' "${php_mongodb:-OFF_OR_UNAVAILABLE}"
printf 'composer=%s\n' "${composer_version:-UNAVAILABLE}"

printf '%s\n' '== review flags =='
for key in PRODUCT_REVIEW_INVITATIONS_ENABLED PRODUCT_REVIEW_XU_ENABLED PRODUCT_REVIEW_REWARD_RECONCILIATION_ENABLED MAIL_DEMO_MODE; do
  found=0
  for service in php-backend; do
    cid="$(docker compose ps -q "$service" 2>/dev/null | head -n1 || true)"
    [ -z "$cid" ] && continue
    env_lines="$(docker inspect "$cid" --format '{{range .Config.Env}}{{println .}}{{end}}')"
    state="$(printf '%s\n' "$env_lines" | awk -F= -v key="$key" '$1==key {print (tolower($2)=="1" || tolower($2)=="true" || tolower($2)=="on") ? "ON" : "OFF"; found=1} END {if(!found) print "UNSET"}')"
    printf '%s=%s\n' "$key" "$state"
    found=1
  done
  [ "$found" -eq 0 ] && printf '%s=UNAVAILABLE\n' "$key"
done

printf '%s\n' '== database target and topology =='
if docker compose exec -T php-backend sh -lc 'command -v mongosh >/dev/null 2>&1'; then
  docker compose exec -T php-backend sh -lc '
    if [ -n "${MONGO_URI:-}" ]; then
      printf "mongo_uri_configured=ON\n"
      printf "mongo_db_name=%s\n" "${MONGO_DB_NAME:-${MONGO_DB:-UNSET}}"
      mongosh "$MONGO_URI" --quiet --eval '\''const h=db.runCommand({hello:1}); print("mongo_replica_set="+(h.setName?"ON":"OFF")); print("mongo_sharded="+(h.msg==="isdbgrid"?"ON":"OFF")); print("mongo_logical_session_minutes="+(h.logicalSessionTimeoutMinutes??"UNAVAILABLE"));'\'' 2>/dev/null || printf "mongo_read=BLOCKED\n"
    else
      printf "mongo_uri_configured=OFF\n"
    fi
  '
else
  printf '%s\n' 'mongosh=UNAVAILABLE'
fi

printf '%s\n' '== upload mounts =='
for service in php-backend nginx; do
  cid="$(docker compose ps -q "$service" 2>/dev/null | head -n1 || true)"
  [ -z "$cid" ] && continue
  printf '%s_upload_mounts=%s\n' "$service" "$(docker inspect -f '{{range .Mounts}}{{if or (eq .Destination "/var/www/html/public/uploads") (eq .Destination "/var/www/html/public/uploads/reviews")}}{{.Destination}}={{.Source}}:rw={{.RW}};{{end}}{{end}}' "$cid")"
done

printf '%s\n' '== schedulers =='
cron_hits="$( (crontab -l 2>/dev/null || true; grep -RhsE 'review|process_review|invitation' /etc/cron.d /etc/cron.* 2>/dev/null || true) | grep -Eic 'review|process_review|invitation' || true)"
timer_hits="$(systemctl list-timers --all --no-legend 2>/dev/null | grep -Eic 'review|invitation' || true)"
supervisor_hits="$(supervisorctl status 2>/dev/null | grep -Eic 'review|invitation' || true)"
printf 'cron_review_entries=%s\n' "$cron_hits"
printf 'systemd_review_timers=%s\n' "$timer_hits"
printf 'supervisor_review_processes=%s\n' "$supervisor_hits"

printf '%s\n' '== backup checks requiring operator evidence =='
printf '%s\n' 'atlas_pitr=OPERATOR_EVIDENCE_REQUIRED'
printf '%s\n' 'database_backup=OPERATOR_EVIDENCE_REQUIRED'
printf '%s\n' 'uploads_backup=OPERATOR_EVIDENCE_REQUIRED'
printf '%s\n' 'restore_drill=OPERATOR_EVIDENCE_REQUIRED'
printf '%s\n' 'inspection_complete=READ_ONLY'
