#!/usr/bin/env bash
# Apply the reviewed main-branch policy. Requires gh auth with repository admin.
set -euo pipefail

repo=${1:-Bichvi/SkinSyntaxVN---Decoding-Your-Skin-Language}
[[ $repo =~ ^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$ ]] || { echo 'Invalid owner/repository' >&2; exit 1; }
command -v gh >/dev/null || { echo 'Install and authenticate GitHub CLI first.' >&2; exit 1; }
gh auth status >/dev/null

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

echo "Protected $repo:main. Verify the exact check name after the first CI run."
