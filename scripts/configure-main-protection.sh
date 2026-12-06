#!/usr/bin/env bash
# Apply the reviewed main-branch policy. Requires gh auth with repository admin.
set -euo pipefail

repo=${1:-Bichvi/SkinSyntaxVN---Decoding-Your-Skin-Language}
[[ $repo =~ ^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$ ]] || { echo 'Invalid owner/repository' >&2; exit 1; }
command -v gh >/dev/null || { echo 'Install and authenticate GitHub CLI first.' >&2; exit 1; }
gh auth status >/dev/null
[[ $(gh api "repos/$repo" --jq '.permissions.admin') == true ]] \
    || { echo 'Repository administrator access is required to enforce the CI gate.' >&2; exit 1; }

gh api --method PUT "repos/$repo/branches/main/protection" --input - <<'JSON'
{
  "required_status_checks": {
    "strict": true,
    "contexts": ["Validate source and deployment config"]
  },
  "enforce_admins": true,
  "required_pull_request_reviews": {
    "dismiss_stale_reviews": true,
    "require_code_owner_reviews": false,
    "required_approving_review_count": 1,
    "require_last_push_approval": true
  },
  "restrictions": null,
  "required_conversation_resolution": true,
  "required_linear_history": true,
  "allow_force_pushes": false,
  "allow_deletions": false,
  "block_creations": false,
  "lock_branch": false,
  "allow_fork_syncing": false
}
JSON

verified=$(gh api "repos/$repo/branches/main/protection" --jq '
  .required_status_checks.strict == true and
  ([.required_status_checks.contexts[]?, .required_status_checks.checks[]?.context]
    | index("Validate source and deployment config") != null) and
  .enforce_admins.enabled == true and
  .required_pull_request_reviews.required_approving_review_count >= 1 and
  .allow_force_pushes.enabled == false and
  .allow_deletions.enabled == false')
[[ $verified == true ]] || { echo 'GitHub did not retain the required PR/CI policy.' >&2; exit 1; }
echo "Verified required CI and PR protection for $repo:main."
