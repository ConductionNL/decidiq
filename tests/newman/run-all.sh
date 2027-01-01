#!/usr/bin/env bash
#
# Decidiq Newman aggregate runner.
#
# Runs every Postman/Newman collection in tests/integration/ against a live
# Nextcloud instance serving the decidiq app. Each collection is self-contained
# and idempotent (it seeds + tears down its own OpenRegister objects), so the
# order they run in does not matter.
#
# Collections covered:
#   - decidiq.postman_collection.json       (council/local-government surface:
#                                             meeting + motion + voting-round +
#                                             decision + settings)
#   - decidiq-publication-anon-read.postman_collection.json
#                                             (anonymous published-predicate read
#                                             contract: a PublicationPayload is
#                                             anon-visible on the ORI harvest feed
#                                             once publicationDate <= now, NOT before,
#                                             and gone after depublicationDate —
#                                             publish-decisions-via-opencatalogi 5.2)
#   - decidiq-named-paper-vote.postman_collection.json
#                                             (roll-call votes recorded by name:
#                                             voting-named-paper-vote-entry)
#   - decidiq-delegation-register.postman_collection.json
#                                             (delegation and mandate register: anon
#                                             read of a published delegation, not of an
#                                             unpublished one, live withdrawal —
#                                             delegatie-mandaatregister REQ-DMR-005)
#   - decidiq-records-management.postman_collection.json
#                                             (archival dossier: form, gather, close
#                                             with gaps, disposition, own category —
#                                             records-management-archiving)
#   - board-portal.postman_collection.json   (enterprise board-portal surface:
#                                             Board / BoardMember / BoardMeeting /
#                                             Resolution / BoardVote / RegulatorExport /
#                                             MultilingualReconciliation — Phase 9 of
#                                             openspec/changes/board-meeting-resolutions)
#
# Usage:
#   ./run-all.sh                                  # defaults: localhost:8080 admin/admin
#   BASE_URL=http://localhost:8080 ./run-all.sh
#   ADMIN_USER=admin ADMIN_PASS=admin ./run-all.sh
#
# Uses a globally-installed `newman` if present, otherwise falls back to
# `npx newman`. Runs are serialised via flock (when available) so concurrent
# CI agents do not trip the Nextcloud brute-force protection.
#
# Exits non-zero on the first collection failure (and continues no further).
#
# SPDX-License-Identifier: EUPL-1.2
# SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>

set -euo pipefail

# Re-exec under an exclusive flock so parallel agents serialise.
LOCK_FILE="/tmp/uiaudit-decidesk.lock"
if [ "${DECIDESK_NEWMAN_LOCKED:-}" != "1" ] && command -v flock >/dev/null 2>&1; then
  export DECIDESK_NEWMAN_LOCKED=1
  exec flock "${LOCK_FILE}" "$0" "$@"
fi

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_ROOT="$(cd "${SCRIPT_DIR}/../.." && pwd)"
INTEGRATION_DIR="${REPO_ROOT}/tests/integration"

BASE_URL="${BASE_URL:-http://localhost:8080}"
ADMIN_USER="${ADMIN_USER:-admin}"
ADMIN_PASS="${ADMIN_PASS:-admin}"

# Authenticated requests use baseUrl; the authorization (no-auth) tests use a
# DIFFERENT host alias so the session cookie that authenticated requests
# establish (host-scoped) is never sent to them.
if [ -n "${NO_AUTH_BASE:-}" ]; then
  NOAUTH_BASE="${NO_AUTH_BASE}"
elif [[ "${BASE_URL}" == *"localhost"* ]]; then
  NOAUTH_BASE="${BASE_URL/localhost/127.0.0.1}"
else
  NOAUTH_BASE="${BASE_URL/127.0.0.1/localhost}"
fi

if command -v newman >/dev/null 2>&1; then
  NEWMAN=(newman)
else
  NEWMAN=(npx --yes newman)
fi

COLLECTIONS=(
  "${INTEGRATION_DIR}/decidiq.postman_collection.json"
  "${INTEGRATION_DIR}/decidiq-lifecycle.postman_collection.json"
  "${INTEGRATION_DIR}/decidiq-member-creates-decision.postman_collection.json"
  "${INTEGRATION_DIR}/decidiq-members-open-written-rounds.postman_collection.json"
  "${INTEGRATION_DIR}/decidiq-meeting-agenda.postman_collection.json"
  "${INTEGRATION_DIR}/decidiq-minutes.postman_collection.json"
  "${INTEGRATION_DIR}/decidiq-user-settings.postman_collection.json"
  "${INTEGRATION_DIR}/decidiq-voting-rules.postman_collection.json"
  "${INTEGRATION_DIR}/decidiq-named-paper-vote.postman_collection.json"
  "${INTEGRATION_DIR}/decidiq-admin-settings.postman_collection.json"
  "${INTEGRATION_DIR}/decidiq-process-config.postman_collection.json"
  "${INTEGRATION_DIR}/decidiq-motion-amendment.postman_collection.json"
  "${INTEGRATION_DIR}/decidiq-publication-anon-read.postman_collection.json"
  "${INTEGRATION_DIR}/decidiq-decisions-report-cut.postman_collection.json"
  "${INTEGRATION_DIR}/decidiq-microsoft-365.postman_collection.json"
  "${INTEGRATION_DIR}/decidiq-long-term-agenda-tracks.postman_collection.json"
  "${INTEGRATION_DIR}/decidiq-delegation-register.postman_collection.json"
  "${INTEGRATION_DIR}/decidiq-records-management.postman_collection.json"
  "${INTEGRATION_DIR}/decidiq-urgent-decision-procedure.postman_collection.json"
  "${INTEGRATION_DIR}/decidiq-paper-summaries.postman_collection.json"
  "${INTEGRATION_DIR}/decidiq-implementation-progress.postman_collection.json"
  "${INTEGRATION_DIR}/decidiq-mandate-remuneration.postman_collection.json"
  "${INTEGRATION_DIR}/decidiq-room-system-link.postman_collection.json"
  "${INTEGRATION_DIR}/board-portal.postman_collection.json"
)

OVERALL_RC=0
for COLLECTION in "${COLLECTIONS[@]}"; do
  if [ ! -f "${COLLECTION}" ]; then
    printf 'run-all.sh: skipping missing collection %s\n' "${COLLECTION}" >&2
    continue
  fi

  printf '\n=== Running %s ===\n' "$(basename "${COLLECTION}")"

  if ! "${NEWMAN[@]}" run "${COLLECTION}" \
    --env-var "baseUrl=${BASE_URL}" \
    --env-var "noAuthBase=${NOAUTH_BASE}" \
    --env-var "adminUser=${ADMIN_USER}" \
    --env-var "adminPass=${ADMIN_PASS}" \
    --ignore-redirects \
    --reporters cli \
    --color on \
    "$@"
  then
    OVERALL_RC=1
    printf '\n!!! Collection failed: %s\n' "$(basename "${COLLECTION}")" >&2
    # Continue running the remaining collections so a single broken contract
    # does not hide regressions in unrelated families.
  fi
done

exit "${OVERALL_RC}"
