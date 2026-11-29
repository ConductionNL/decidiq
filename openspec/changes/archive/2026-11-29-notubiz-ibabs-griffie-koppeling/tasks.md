# Tasks: NOTUBIZ and iBabs griffie link (rescoped onto integriq)

> Rescope (coordinator decision 29 Nov 2026, option (a), FINISH-ORDER.md DECISIONS): integriq already ships the read side of this link: `NotuBizConnectorService`, `IBabsConnectorService` (archived integriq change `2026-06-14-ibabs-notubiz-connector`) and `RISPollJob` (archived integriq change `2026-06-15-decidesk-ris-import-bundle`). integriq is the integration layer (ADR-019); decidiq does not build a second client per vendor, a second credential store or a second poll schedule. See integriq `openspec/changes/ori-public-serving/decidesk-note.md`.
>
> What stays in decidiq: the objects that record where a decidiq object came from (`ExternalIdentifier`) and where a sync met a simultaneous edit (`SyncConflict`), and the griffie-facing screens that resolve those conflicts. The dropped tasks are listed in section 5 and stay readable in this file's git history.

## 1. Schemas in decidiq's register

- [x] 1.1 Add the register fragment `lib/Settings/register.d/146-sync-bindings-and-conflicts.json` with two schemas:
  - `ExternalIdentifier` (slug `external-identifier`): `localObjectType`, `localObjectId`, `provider` (enum `notubiz`, `ibabs`), `externalId`, `externalUrl`, `externalEtag`, `lastSyncedAt`, `lastModifiedLocal`, `lastModifiedExternal`.
  - `SyncConflict` (slug `sync-conflict`): `externalIdentifier` (ref), `localObjectType`, `localObjectId`, `field`, `localValue`, `externalValue`, `localChangedBy`, `localChangedAt`, `externalChangedBy`, `externalChangedAt`, `detectedAt`, `status` (enum `open`, `resolved-local`, `resolved-external`, `resolved-merged`), `resolvedBy`, `resolvedAt`, `resolution`.
  Read and write for the secretariat (griffie) and admins only. Example objects in the municipality example set (2 bindings, 2 conflicts: one open, one resolved).
  **Acceptance:** register tests pass; the fragment merges at load; the example set validates against the schemas.

- [x] 1.2 No domain schema change: an `ExternalIdentifier` points at the decidiq object (`localObjectType` + `localObjectId`, design D1), so Meeting, AgendaItem and the other domain schemas stay as they are. Existing decidiq schemas already carry what the original 1.2/`FractieRol` asked for: a member's faction is `Membership.faction` (register.d/106), fraction roles are `Post`s on the faction body (register.d/99), attendance is `MeetingAttendance` (register.d/103), written and oral questions are `MondelingeVraag`/`TechnischeVraag`.
  **Acceptance:** no new property on a domain schema; this task closes with 1.1.

## 2. Conflict recording and resolution

- [x] 2.1 `SyncConflictService::record()`: integriq (or any importer) reports a field it found changed on both sides since the binding's `lastSyncedAt`; decidiq stores one open `SyncConflict` per (binding, field), and a second report for the same open (binding, field) updates that conflict's external side instead of adding another.
  **Acceptance:** unit tests for a new conflict, the repeated report and a report for an unknown binding (refused).

- [x] 2.2 `SyncConflictService::resolve()` with resolution `local`, `external` or `merged` (with a merged value): `external` and `merged` write the chosen value into the decidiq object's field; `local` keeps it. The conflict records `status`, `resolvedBy`, `resolvedAt` and `resolution`; the binding's `lastSyncedAt` moves to now. A resolved conflict cannot be resolved again. Sending the chosen value back to the provider is integriq's (section 5).
  **Acceptance:** unit tests for all three paths, the second-resolve refusal and a merged resolution without a value (refused).

- [x] 2.3 API: `POST /api/sync-conflicts` (record) and `POST /api/sync-conflicts/{id}/resolve`, admin or secretariat only.
  **Acceptance:** controller unit tests for 201/200, 400 on bad input, 403 for another user, 404 for an unknown id or binding.
  Done: `SyncConflictService`, `SyncConflictController`, register fragment 146 + example and demo objects; the open-conflict lookup (`findOpenConflict`) is public so the screens can use it.

## 3. Screens

- [x] 3.1 Manifest pages over the nextcloud-vue index and detail widgets: "Sync conflicts" (index of `sync-conflict`, open ones first) and the conflict detail with both values side by side and the Keep decidiq value / Take external value / Merge actions calling 2.2.
  **Acceptance:** `npm run check:manifest` passes; a vitest for the action wiring.

- [x] 3.2 Escalation (REQ-NIK-004 'Conflict escalation alert'): a daily job notifies the secretariat and admins of each conflict open for more than 7 days, once per conflict.
  **Acceptance:** unit test for the 7-day cut and the once-only notice.

- [x] 3.3 e2e spec `tests/e2e/sync-conflicts.spec.ts` from the REQ-NIK-004 scenarios. Run live 29 Nov 2026 on a sandbox Nextcloud 34 + PostgreSQL 16 with OpenRegister main and the municipality example set: 4/4 passed.

## 4. Documentation

- [x] 4.1 `docs/features/sync-conflicts.md`: what a sync conflict is, who sees it, the three resolutions, and that the NOTUBIZ/iBabs connection itself is configured in integriq.

## 5. Moved to integriq (not built in decidiq)

Dropped by the rescope; integriq owns them on its existing connectors (a change there, not new adapters):

- Original 2.1-2.4 (NOTUBIZ adapter, client, field mapper, jobs): `NotuBizConnectorService` + `RISPollJob`.
- Original 3.1-3.5 (iBabs adapter, client, mapper, webhook controller, jobs): `IBabsConnectorService` + `RISPollJob`; webhooks are a follow-up change in integriq if wanted.
- Original 4.1-4.6 (sync orchestration, pull/push, CRDT detection): integriq's poll job lands the data; it reports both-sides edits to decidiq through 2.1. Push-back is a write-back change in integriq.
- Original 5.1 and 5.3 (sync status dashboard, sync-failure alerting), 6.1-6.2 (per-organisation provider credentials), 7.1-7.3 (sync integration, vendor contract and performance tests), 8.2-8.3 (openconnector migration, pilot deploy), 9.1 (deduplication check: done by this rescope) and 10.1 (openconnector seed data: replaced by 1.1's example objects). `SyncJob` is not built: integriq logs its own runs.
