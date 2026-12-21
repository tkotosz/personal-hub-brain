#!/usr/bin/env bash
# Run once from the new repository after pushing main. Re-run to check the settings.
set -euo pipefail

repo=$(gh repo view --json nameWithOwner --jq .nameWithOwner)
api="repos/$repo"
rules=${1:-.github/ci-ruleset.json}
branch=$(gh api "$api" --jq .default_branch)
[[ $branch == main ]] || { echo "CI expects main. Check the target repository and workflows." >&2; exit 1; }
echo "Configuring Dependabot for $repo ($branch)"
expected=$(jq -ce '[.rules[] | select(.type == "required_status_checks") |
    .parameters.required_status_checks[].context] | select(length > 0)' "$rules")

# Never replace existing rules or silently drop a required check.
checks() {
    gh api "$api/rules/branches/$branch" | jq -c '[.[] | select(.type == "required_status_checks") |
        .parameters.required_status_checks[] | select(.integration_id == 15368) | .context]'
}
active=$(checks)
if [[ $active == '[]' ]]; then
    gh api -X POST "$api/rulesets" --input "$rules" --silent
    active=$(checks)
fi
missing=$(jq -cn --argjson expected "$expected" --argjson active "$active" '$expected - $active')
[[ $missing == '[]' ]] || { echo "Missing required GitHub Actions checks: $missing" >&2; exit 1; }

gh api -X PUT "$api/vulnerability-alerts" --silent
gh api -X PUT "$api/automated-security-fixes" --silent
gh api "$api/vulnerability-alerts" --silent
gh api "$api/automated-security-fixes" | jq -e '.enabled == true and .paused == false' >/dev/null
gh repo edit "$repo" --enable-auto-merge
gh api "$api" | jq -e '.allow_auto_merge == true' >/dev/null
echo "Verified required checks, Dependabot alerts, security updates and auto-merge for $repo."
