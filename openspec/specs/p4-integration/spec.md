---
status: done
---

# p4-integration Specification

## Purpose
Exposes Decidiq governance data to external systems through a versioned public REST API following Dutch REST-API Design Rules, OAuth 2.0 read scopes, and ORI API 1.4 endpoints for organizations, persons, meetings, motions, votes, and minutes. The capability also synchronizes meetings and action items to CalDAV calendars, links Nextcloud Files to governance objects, integrates Nextcloud Talk video calls, publishes governance events as CloudEvents to n8n and OpenConnector webhooks, and supports reverse-proxy deployment with configurable base URLs.

## Requirements

### Requirement: REQ-API-001 — Public REST API foundation
The system SHALL expose a versioned public REST API at `/index.php/apps/decidiq/api/v1/` following the Dutch REST-API Design Rules. All endpoints SHALL support pagination via `_page` and `_limit` query parameters. Responses SHALL include `total`, `page`, `pages`, and `results` fields. Authentication SHALL use Nextcloud session tokens. Public endpoints SHALL be annotated `#[PublicPage]` + `#[NoCSRFRequired]` and SHALL register a CORS `OPTIONS` route.

**OCP interfaces used:** `OCP\AppFramework\Http\JSONResponse`, `OCP\IRequest`, `OCP\AppFramework\Controller`

#### Scenario: Paginated list response

@e2e exclude an API answer with no screen; proven by tests/Unit/Controller/ApiControllerReadTest.php (testIndexReturnsEnvelopeWithOffset: total/page/pages/results envelope, _limit and the page's offset passed to OpenRegister) (phpunit)

- **GIVEN** an authenticated request to any list endpoint
- **WHEN** `?_page=2&_limit=10` is provided
- **THEN** the response SHALL include `{ "total": N, "page": 2, "pages": M, "results": [...] }` with exactly 10 items (or fewer on the last page)

#### Scenario: Unauthenticated request rejected

@e2e exclude an API answer with no screen; proven by tests/Unit/Controller/ApiControllerReadTest.php (testIndexUnauthenticatedIs401, testShowUnauthenticatedIs401) (phpunit)

- **WHEN** a request is made to a protected endpoint without a valid Nextcloud session token
- **THEN** the response SHALL be HTTP 401 with `{ "message": "Unauthorized" }`

#### Scenario: CORS preflight handled

@e2e exclude a transport-level API answer with no screen; proven by tests/Unit/Controller/OriControllerTest.php (testPreflightReturnsCorsHeaders) asserting 200 and the three CORS headers (phpunit)
- **WHEN** an HTTP OPTIONS request is sent to any `/api/v1/` endpoint
- **THEN** the response SHALL include `Access-Control-Allow-Origin`, `Access-Control-Allow-Methods`, and `Access-Control-Allow-Headers` headers with HTTP 200

#### Scenario: Invalid pagination parameter

@e2e exclude an API answer with no screen; proven by tests/Unit/Controller/ApiControllerReadTest.php (testIndexInvalidPaginationIs400: limit over 100, zero limit, zero page) (phpunit)

- **WHEN** `_limit` exceeds 100 or is non-numeric
- **THEN** the response SHALL be HTTP 400 with `{ "message": "Invalid pagination parameters" }`

---

### Requirement: REQ-API-002 — Governance entity read endpoints
The system SHALL expose read-only GET endpoints for all primary governance entities. Entities SHALL be serialized using their Schema.org type annotations. Each endpoint SHALL support field-level filtering via query parameters matching entity property names.

**Entities and Schema.org types:**
- `GET /api/v1/governance-bodies` → `org:Organization` (filter: `domain`, `bodyType`)
- `GET /api/v1/governance-bodies/{id}` → single `org:Organization`
- `GET /api/v1/persons` → `foaf:Person` (filter: `email`)
- `GET /api/v1/persons/{id}` → single `foaf:Person` with `ContactDetail` relations
- `GET /api/v1/memberships` → `org:Membership` (filter: `role`, `party`)
- `GET /api/v1/meetings` → `meeting:Meeting` (filter: `lifecycle`, `meetingType`, `scheduledDate[gte]`, `scheduledDate[lte]`)
- `GET /api/v1/meetings/{id}` → single `meeting:Meeting`
- `GET /api/v1/motions` → `opengov:Motion` (filter: `lifecycle`, `motionType`)
- `GET /api/v1/voting-rounds` → `opengov:VoteEvent` (filter: `result`)
- `GET /api/v1/votes` → `opengov:Vote` (filter: `votingRoundId`)
- `GET /api/v1/agenda-items` → `meeting:AgendaItem` (filter: `itemType`)
- `GET /api/v1/minutes` → `meeting:Report` (filter: `lifecycle`)

#### Scenario: Filter meetings by lifecycle

@e2e exclude an API answer with no screen; proven by tests/Unit/Controller/ApiControllerReadTest.php (testIndexMeetingsPassesLifecycleAndDateRange: lifecycle=scheduled reaches the OpenRegister filter) (phpunit)

- **WHEN** `GET /api/v1/meetings?lifecycle=scheduled` is requested with a valid session
- **THEN** the response SHALL contain only Meeting objects where `lifecycle = "scheduled"`

#### Scenario: Retrieve single governance body
- **WHEN** `GET /api/v1/governance-bodies/{id}` is requested with a valid UUID
- **THEN** the response SHALL return the GovernanceBody serialized as `org:Organization` with all properties defined in ADR-000

#### Scenario: Unknown resource returns 404

@e2e exclude an API answer with no screen; proven by tests/Unit/Controller/OriControllerTest.php (testUnknownResourceIs404) (phpunit)
- **WHEN** `GET /api/v1/meetings/{nonexistent-uuid}` is requested
- **THEN** the response SHALL be HTTP 404 with `{ "message": "Not found" }`

#### Scenario: Date range filter on meetings

@e2e exclude an API answer with no screen; proven by tests/Unit/Controller/ApiControllerReadTest.php (testIndexMeetingsPassesLifecycleAndDateRange: gte 2025-06-01, lte through 2025-06-30T23:59:59) (phpunit)

- **WHEN** `GET /api/v1/meetings?scheduledDate[gte]=2025-06-01&scheduledDate[lte]=2025-06-30` is requested
- **THEN** the response SHALL contain only meetings with `scheduledDate` within June 2025

---

### Requirement: REQ-API-003 — API error envelope
All API error responses SHALL use a consistent JSON envelope. HTTP 4xx responses SHALL include `{ "message": "<human-readable error>", "code": <HTTP status> }`. HTTP 5xx responses SHALL NOT include stack traces or internal exception details.

#### Scenario: Server error without stack trace

@e2e exclude an API answer with no screen; proven by tests/Unit/Controller/ApiControllerReadTest.php (testIndexFailureIsLoggedAnd500, testShowFailureIsLoggedAnd500: 500 with only message and code) (phpunit)

- **WHEN** an internal exception occurs during API request processing
- **THEN** the response SHALL be HTTP 500 with `{ "message": "Internal server error", "code": 500 }` and SHALL NOT expose PHP exception messages or stack traces

#### Scenario: Validation error with message

@e2e exclude an API answer with no screen; proven by tests/Unit/Controller/ApiControllerReadTest.php (testIndexMalformedFilterIs400: "Invalid value for parameter 'domain'", code 400) (phpunit)

- **WHEN** a required filter parameter has an invalid format
- **THEN** the response SHALL be HTTP 400 with `{ "message": "Invalid value for parameter 'domain'", "code": 400 }`

---

### Requirement: REQ-API-004 — API health check
The system SHALL expose `GET /api/v1/health` as a public endpoint (no authentication required) returning the Nextcloud instance base URL, Decidiq app version, and OpenRegister connection status. This endpoint SHALL be used to verify reverse proxy base URL configuration.

#### Scenario: Health check response structure
- **WHEN** `GET /api/v1/health` is requested (no authentication)
- **THEN** the response SHALL be HTTP 200 with `{ "status": "ok", "baseUrl": "https://...", "version": "x.y.z", "openregister": "connected" }`

@e2e exclude an unauthenticated JSON endpoint with no screen: covered by tests/Unit/Controller/HealthControllerEngineTest.php::testAHealthyEngineIsConnected (phpunit), which asserts HTTP 200 and the exact status/baseUrl/version/openregister body

#### Scenario: Health check shows degraded state
- **WHEN** OpenRegister is unavailable
- **THEN** `GET /api/v1/health` SHALL return HTTP 200 with `{ "status": "degraded", "openregister": "unavailable" }`

@e2e exclude an unauthenticated JSON endpoint with no screen: covered by tests/Unit/Controller/HealthControllerStatusOptionsTest.php::testDegradedBodyReportsTheInstalledVersion (phpunit), which asserts HTTP 200, status degraded and openregister unavailable

---

### Capability: icalendar-sync

The system MUST provide the icalendar-sync capability as specified by the REQ-ICAL requirements below.

#### Scenario: icalendar-sync requirements apply
- **WHEN** the icalendar-sync capability is exercised
- **THEN** the system MUST satisfy the REQ-ICAL requirements defined in this group

---

### Requirement: REQ-ICAL-001 — Per-governance-body CalDAV calendar
Meetings SHALL reach Nextcloud Calendar through OpenRegister's calendar provider (openregister calendar-integration), not through calendars decidiq creates with `CalDavBackend`. The Meeting schema declares its dates (`configuration.calendarProvider`, register fragment 92-meeting-calendar-feed), so every user who may read meetings sees a read-only "Meeting" calendar holding the meetings that user may see. A calendar for one governance body is an OpenRegister saved view of meetings filtered on that body and presented as a calendar; decidiq SHALL NOT create calendars in a repair step.

**OCP interfaces used:** none in decidiq; OpenRegister registers the calendars (`OCP\Calendar\ICalendarProvider`).

#### Scenario: Calendar created on repair

@e2e exclude a property of the register and of lib/, not of a page; proven by tests/Unit/Settings/MeetingCalendarFeedRegisterTest.php (testTheMeetingDeclaresItsDatesForTheFeed: the meeting declares calendarProvider for OpenRegister; testDecidiqWritesNoCalendarOfItsOwn: no decidiq code touches CalDavBackend or creates a calendar) (phpunit)

- **WHEN** decidiq is installed and its register is imported
- **THEN** every user who may read meetings has a read-only "Meeting" calendar in Nextcloud Calendar, and nothing is written to `CalDavBackend`

#### Scenario: Idempotent calendar creation

@e2e exclude a property of the register and of lib/, not of a page; proven by tests/Unit/Settings/MeetingCalendarFeedRegisterTest.php (testDecidiqWritesNoCalendarOfItsOwn: the calendar is derived from the schema declaration, decidiq stores and creates none, so a second import adds none) (phpunit)

- **WHEN** the register import or repair step runs a second time
- **THEN** there is still exactly one "Meeting" calendar per user (it is derived from the schema, not stored)

---

### Requirement: REQ-ICAL-002 — Meeting synchronization to VEVENT
Each Meeting with a `scheduledDate` SHALL appear as a VEVENT on that calendar and in OpenRegister's subscribable calendar feed, read from the meeting itself on every request, so a created, moved or cancelled meeting shows at the client's next refresh. The VEVENT carries:

| iCal property | Source field | Notes |
|---|---|---|
| `SUMMARY` | `Meeting.title` | |
| `DTSTART` | `Meeting.scheduledDate` | With timezone |
| `DTEND` | `Meeting.endDate` | 120 minutes after the start when empty |
| `LOCATION` | `Meeting.location` | Only when set |
| `URL` | the meeting in OpenRegister | Absolute, on the instance's public address |
| `UID` | Meeting UUID | Stable identifier for sync (`openregister-<schema>-<uuid>-scheduledDate@...`) |

The calendar is read-only: a CalDAV client cannot change a meeting through it. Meetings are rescheduled in decidiq, where the change lands in the meeting's audit trail.

#### Scenario: Meeting creation creates VEVENT
- **WHEN** a new Meeting with a `scheduledDate` is created in Decidiq
- **THEN** its VEVENT is on the "Meeting" calendar and in the feed at the next read

#### Scenario: Meeting reschedule updates VEVENT
- **WHEN** `Meeting.scheduledDate` is updated
- **THEN** the VEVENT `DTSTART` SHALL be updated to match

#### Scenario: External VEVENT edit updates meeting scheduling fields
- **WHEN** an external CalDAV client tries to change `DTSTART`, `DTEND`, `LOCATION` or `SUMMARY` of a meeting's VEVENT
- **THEN** the write is refused (HTTP 403) and the Meeting is unchanged; the change is made in decidiq instead

#### Scenario: External edit to X-DECIDESK-* fields is ignored
- **WHEN** an external CalDAV client attempts to modify any property of a meeting's VEVENT, `X-DECIDESK-*` included
- **THEN** the Meeting lifecycle SHALL NOT change

---

### Requirement: REQ-ICAL-003 — ActionItem synchronization to VTODO
An ActionItem SHALL be a CalDAV VTODO, the authoritative record (action-item-board-via-deck-leaf REQ-AI-DECK-001 and -004), written through OpenRegister's task service in the acting user's task calendar. The VTODO holds `SUMMARY` (title), `DESCRIPTION`, `DUE` (dueDate), the assignee and `STATUS` mapped from taskStatus: `open` → `NEEDS-ACTION`, `in-progress` → `IN-PROCESS`, `completed` → `COMPLETED` (`ActionItemWriter`).

#### Scenario: ActionItem creates VTODO
- **WHEN** an ActionItem is created
- **THEN** a corresponding VTODO SHALL appear in the acting user's task calendar

#### Scenario: ActionItem completion syncs VTODO status
- **WHEN** `ActionItem.taskStatus` changes to `completed`
- **THEN** the VTODO `STATUS` SHALL be set to `COMPLETED` and `COMPLETED` timestamp SHALL be set

---

### Requirement: REQ-ICAL-004 — CalDAV backfill background job
No backfill job SHALL be needed: the "Meeting" calendar and the feed read the meetings themselves, so meetings that existed before deployment appear like new ones, each once (one `UID` per meeting). Action items have no pre-VTODO store to backfill after the legacy migration (REQ-AI-DECK-003 and -010).

#### Scenario: Backfill creates missing VEVENT entries

@e2e exclude a property of the register and of lib/, not of a page; proven by tests/Unit/Settings/MeetingCalendarFeedRegisterTest.php (testDecidiqWritesNoCalendarOfItsOwn: no backfill job and no stored calendar objects; the feed reads every meeting with a scheduledDate, one UID per meeting) (phpunit)

- **WHEN** decidiq is deployed on an instance with existing Meeting objects
- **THEN** every existing Meeting with a `scheduledDate` is on the "Meeting" calendar without a job having run
- **THEN** no Meeting appears twice

---

### Capability: nextcloud-files-integration

The system MUST provide the nextcloud-files-integration capability as specified by the REQ-FILES requirements below.

#### Scenario: nextcloud-files-integration requirements apply
- **WHEN** the nextcloud-files-integration capability is exercised
- **THEN** the system MUST satisfy the REQ-FILES requirements defined in this group

---

### Requirement: REQ-FILES-001 — Link Nextcloud Files to governance objects
The system SHALL allow users to link Nextcloud Files nodes (files or folders) to Meeting, Motion, and Minutes objects via a file picker modal. Links SHALL be stored as OpenRegister relations of type `document` with the Nextcloud Files node ID as the target reference. A governance object MAY have multiple linked files.

**OCP interfaces used:** `OCP\Files\IRootFolder`, `OCP\Files\Node`, `OCP\Files\Events\Node\NodeDeletedEvent`

#### Scenario: User links a file to a meeting
- **GIVEN** a Meeting detail page in Decidiq
- **WHEN** the user opens the "Add document" file picker and selects a file from Nextcloud Files
- **THEN** the file SHALL appear in the meeting's linked documents section
- **THEN** an OpenRegister relation of type `document` SHALL be created between the Meeting and the Nextcloud Files node

#### Scenario: Linked files displayed on detail page
@e2e tests/e2e/p4-integration/meeting-linked-files.spec.ts
- **WHEN** a user opens a Meeting detail page
- **THEN** all linked Nextcloud Files SHALL be listed with filename, file size, and a download link

#### Scenario: File picker respects Nextcloud permissions
- **WHEN** a user browses for files in the picker
- **THEN** only files the user has Nextcloud read permission to SHALL be selectable

---

### Requirement: REQ-FILES-002 — Automatic relation cleanup on file deletion
The system SHALL listen to `OCP\Files\Events\Node\NodeDeletedEvent` and remove all OpenRegister relations that reference the deleted Nextcloud Files node. This SHALL prevent dangling document references on governance objects.

#### Scenario: Deleted file link removed from meeting
- **WHEN** a Nextcloud file linked to a Meeting is deleted from Files
- **THEN** the corresponding relation SHALL be removed from the Meeting object
- **THEN** the file SHALL no longer appear in the Meeting's linked documents section

---

### Requirement: REQ-FILES-003 — File unlinking by user
The system SHALL allow users with edit permission on a governance object to manually remove a linked file from the document list without deleting the file from Nextcloud Files.

#### Scenario: User removes document link
- **WHEN** the user clicks "Remove" next to a linked file on a Meeting detail page
- **THEN** the OpenRegister relation SHALL be deleted
- **THEN** the file SHALL remain in Nextcloud Files unmodified

---

### Capability: nextcloud-talk-integration

The system MUST provide the nextcloud-talk-integration capability as specified by the REQ-TALK requirements below.

#### Scenario: nextcloud-talk-integration requirements apply
- **WHEN** the nextcloud-talk-integration capability is exercised
- **THEN** the system MUST satisfy the REQ-TALK requirements defined in this group

---

### Requirement: REQ-TALK-001 — Launch video call from meeting UI
The system SHALL display a "Launch video call" button on Meeting detail pages where `Meeting.meetingMode = "digital"` or `"hybrid"`. Clicking the button SHALL create a Nextcloud Talk room scoped to the meeting and open the Talk deep-link URL in a new browser tab. The Talk room token SHALL be stored on the Meeting object as a metadata field for persistent reuse.

**OCP interfaces used:** `OCP\IAppManager` (capability check), Nextcloud Talk OCS API `POST /ocs/v2.php/apps/spreed/api/v4/room`

#### Scenario: Launch video call creates Talk room
@e2e tests/e2e/p4-integration/talk-video-call.spec.ts
- **GIVEN** a Meeting with `meetingMode = "digital"` and no existing Talk room
- **WHEN** the user clicks "Launch video call"
- **THEN** a Nextcloud Talk room SHALL be created named after the Meeting title
- **THEN** the room token SHALL be stored on the Meeting object
- **THEN** the user's browser SHALL open the Talk deep-link URL

#### Scenario: Subsequent launch reuses existing room
@e2e tests/e2e/p4-integration/talk-video-call.spec.ts
- **WHEN** the user clicks "Launch video call" on a Meeting that already has a Talk room token
- **THEN** no new Talk room SHALL be created
- **THEN** the browser SHALL open the existing Talk room URL

#### Scenario: Button hidden when Talk not installed
- **WHEN** Nextcloud Talk app is not installed or not enabled
- **THEN** the "Launch video call" button SHALL NOT be displayed
- **THEN** an administrator warning SHALL appear in Settings → Decidiq → Integration

---

### Requirement: REQ-TALK-002 — Talk room participant access
The system SHALL configure Talk room participants based on the meeting's ATTENDEEs (derived from Person/Membership relations). Talk room access SHALL be restricted to the listed participants when `Meeting.lifecycle` is `scheduled` or `opened`.

#### Scenario: Participants granted Talk room access
@e2e tests/e2e/p4-integration/talk-video-call.spec.ts
- **WHEN** a Talk room is created for a meeting with 5 linked Membership participants
- **THEN** the 5 participants SHALL be added as Talk room members
- **THEN** uninvited Nextcloud users SHALL NOT be able to join the room directly

---

### Requirement: REQ-TALK-003 — Talk room link in meeting notification
The system SHALL include the Talk room deep-link URL in meeting participation notifications sent to participants when a digital or hybrid meeting is scheduled.

#### Scenario: Talk link included in meeting notification
- **GIVEN** a digital Meeting with a Talk room token and linked participants
- **WHEN** the meeting invitation notification is sent
- **THEN** the notification SHALL contain the Talk deep-link URL

---

### Capability: n8n-webhook-events

The system MUST provide the n8n-webhook-events capability as specified by the REQ-N8N requirements below.

#### Scenario: n8n-webhook-events requirements apply
- **WHEN** the n8n-webhook-events capability is exercised
- **THEN** the system MUST satisfy the REQ-N8N requirements defined in this group

---

### Requirement: REQ-N8N-001 — Governance event publication via CloudEvents
Decidiq's governance objects SHALL reach n8n and other receivers through OpenRegister's webhooks (`WebhookService`), not through a decidiq-owned dispatcher. A webhook with `configuration.useCloudEvents: true` delivers each OpenRegister object event as a CloudEvents 1.0 envelope: `specversion: "1.0"`, `id` (UUID), `source` (the webhook's `cloudEventSource`, e.g. `/decidiq`), `type` (the OpenRegister event, e.g. `OCA\OpenRegister\Event\ObjectCreatedEvent`, `ObjectUpdatedEvent`, `ObjectDeletedEvent`), `time` (ISO 8601), `datacontenttype: application/json` and `data` holding `register`, `schema`, `objectUuid`, `action` and the serialized object. A receiver tells a meeting from a motion or a decision by `data.schema`, and a lifecycle step by the object's `lifecycle` in an update.

#### Scenario: Motion adopted event dispatched
- **WHEN** a Motion's lifecycle changes to `adopted`
- **THEN** every enabled webhook subscribed to object updates SHALL receive a CloudEvent whose `data` holds the Motion UUID, its schema and the updated object (title, lifecycle `adopted`, governing body)

#### Scenario: CloudEvents envelope structure
- **WHEN** any governance event is dispatched to a webhook with `useCloudEvents`
- **THEN** the HTTP POST body SHALL include `specversion`, `id`, `source`, `type`, `time`, and `data` fields

---

### Requirement: REQ-N8N-002 — n8n webhook endpoint configuration
Administrators SHALL configure n8n (and any other) endpoints on OpenRegister's Webhooks page (`/apps/openregister/webhooks`, API `/api/webhooks`), where each endpoint holds a URL, the events it listens to, optional filters, an optional HMAC signing secret, a retry policy (exponential, 3 attempts by default) and its delivery log (`/apps/openregister/webhooks/logs`). Decidiq SHALL NOT keep a second webhook store. A loopback or private target needs the admin-only `configuration.allowPrivateTargets`.

#### Scenario: Admin adds n8n webhook endpoint
- **GIVEN** OpenRegister's Webhooks page
- **WHEN** the admin enters an n8n webhook URL, picks the object events and saves
- **THEN** the endpoint SHALL be stored as a webhook in OpenRegister
- **THEN** decidiq's object events SHALL be delivered to the configured n8n URL

#### Scenario: Test delivery from admin UI
- **WHEN** the admin clicks "Test" on a configured endpoint (`POST /api/webhooks/{id}/test`)
- **THEN** a test event SHALL be sent to the endpoint
- **THEN** the answer SHALL say whether delivery succeeded, and the attempt SHALL appear in the log with its HTTP status

#### Scenario: Failed delivery logged
- **WHEN** an endpoint returns HTTP 5xx, is unreachable or is refused by the outbound URL guard
- **THEN** the `WebhookService` SHALL retry with exponential backoff (3 attempts)
- **THEN** delivery failures SHALL be visible in the webhooks log

---

### Requirement: REQ-N8N-003 — Webhook HMAC signing
When an HMAC signing secret is configured for a webhook endpoint, the system SHALL include an `X-Webhook-Signature` header holding the hex HMAC-SHA256 of the request body under that secret, so the receiver (n8n) can verify the event.

#### Scenario: HMAC signature header present
- **WHEN** a governance event is dispatched to an endpoint with a configured HMAC secret
- **THEN** the HTTP request SHALL include `X-Webhook-Signature: {hex-digest}` and the digest SHALL match the body

---

### Capability: openconnector-webhooks

The system MUST provide the openconnector-webhooks capability as specified by the REQ-CONN requirements below.

#### Scenario: openconnector-webhooks requirements apply
- **WHEN** the openconnector-webhooks capability is exercised
- **THEN** the system MUST satisfy the REQ-CONN requirements defined in this group

---

### Requirement: REQ-CONN-001 — OpenConnector webhook subscriptions
Third-party systems (ERP, CRM, case management, OpenConnector/integriq) SHALL subscribe the same way as n8n: an OpenRegister webhook with the same event types and envelope (REQ-N8N-001). There is one kind of endpoint; any number may subscribe to the same events.

#### Scenario: OpenConnector endpoint receives governance event
- **WHEN** a governance event is triggered (e.g., decision adopted)
- **THEN** all subscribed endpoints SHALL receive the CloudEvent via HTTP POST with a JSON body

#### Scenario: OpenConnector and n8n endpoints coexist
- **WHEN** two webhooks, one for n8n and one for OpenConnector, listen to the same object event
- **THEN** both endpoints SHALL receive the event independently

---

### Requirement: REQ-CONN-002 — OpenConnector delivery status monitoring
OpenRegister's webhooks log SHALL show, per delivery, the event, the attempt number, the HTTP status and whether it succeeded, and each webhook SHALL carry its last triggered, last success and last failure times and delivery counts. Administrators SHALL be able to re-trigger a failed delivery (`POST /api/webhooks/logs/{logId}/retry`).

#### Scenario: Admin retries failed delivery
- **GIVEN** a webhook delivery that failed
- **WHEN** the admin clicks "Retry" in the webhooks log
- **THEN** the event SHALL be re-dispatched to the endpoint
- **THEN** the log SHALL be updated with the new attempt result

---

### Capability: oauth-applications

The system MUST provide the oauth-applications capability as specified by the REQ-OAUTH requirements below.

#### Scenario: oauth-applications requirements apply
- **WHEN** the oauth-applications capability is exercised
- **THEN** the system MUST satisfy the REQ-OAUTH requirements defined in this group

---

### Requirement: REQ-OAUTH-001 — OAuth 2.0 application registration
The system SHALL define Decidiq-specific OAuth 2.0 read scopes via Nextcloud's `oauth2` app. External applications SHALL register via the standard Nextcloud OAuth2 client registration UI. Decidiq SHALL add the following scope definitions to the Nextcloud scope registry:

| Scope | Access granted |
|---|---|
| `meetings:read` | Read Meeting, AgendaItem objects |
| `motions:read` | Read Motion, Amendment, VotingRound, Vote objects |
| `votes:read` | Read Vote, VotingRound objects (alias for transparency apps) |
| `governance-bodies:read` | Read GovernanceBody, Person, Membership, Post objects |

**OCP interfaces used:** `OCP\Security\OAuth\IClientMapper`, Nextcloud `oauth2` app

#### Scenario: External app requests meetings:read scope
- **GIVEN** an OAuth 2.0 client registered in Nextcloud with `meetings:read` scope
- **WHEN** a user authorizes the client
- **THEN** the client receives a token granting access to `GET /api/v1/meetings` and `GET /api/v1/agenda-items`
- **THEN** access to `GET /api/v1/motions` SHALL be denied (out of scope)

#### Scenario: Token-authenticated API request succeeds
- **WHEN** `GET /api/v1/meetings` is requested with a valid Bearer token with `meetings:read` scope
- **THEN** the response SHALL be HTTP 200 with the meetings list

#### Scenario: Token with insufficient scope rejected
- **WHEN** `GET /api/v1/governance-bodies` is requested with a token that only has `meetings:read` scope
- **THEN** the response SHALL be HTTP 403 with `{ "message": "Insufficient scope" }`

---

### Requirement: REQ-OAUTH-002 — OAuth token validation middleware
The system's API controllers SHALL validate Bearer tokens using Nextcloud's built-in OAuth2 token validation. Token expiry, scope enforcement, and revocation checks SHALL be delegated entirely to the `oauth2` app. Decidiq SHALL NOT implement custom token validation logic.

#### Scenario: Expired token rejected
- **WHEN** an API request is made with an expired Bearer token
- **THEN** the response SHALL be HTTP 401 with `{ "message": "Token expired" }`

#### Scenario: Revoked token rejected immediately
- **WHEN** an OAuth token is revoked via Nextcloud Settings
- **THEN** subsequent API requests with that token SHALL be rejected with HTTP 401

---

### Requirement: REQ-OAUTH-003 — Authorization code flow with PKCE
External applications SHALL authenticate using OAuth 2.0 Authorization Code flow with PKCE (RFC 7636) as provided by the Nextcloud `oauth2` app. The authorization endpoint, token endpoint, and redirect URI validation SHALL be handled entirely by the Nextcloud `oauth2` app. Decidiq SHALL document the flow in `docs/api.md`.

#### Scenario: Authorization code flow completes
- **GIVEN** an external application registered in Nextcloud with `governance-bodies:read` scope
- **WHEN** the application initiates Authorization Code + PKCE flow and the user approves
- **THEN** the application receives an access token valid for Decidiq API calls

---

### Requirement: REQ-OAUTH-004 — Scope documentation published
The system SHALL include `docs/api.md` documenting all available OAuth scopes, the authorization flow, example requests with Bearer token headers, and instructions for registering an OAuth client in Nextcloud.

#### Scenario: API documentation accessible
- **WHEN** a developer accesses `docs/api.md` in the Decidiq repository
- **THEN** the document SHALL list all scopes, describe the authorization flow, and include at least one complete cURL example per scope

---

### Capability: reverse-proxy-support

The system MUST provide the reverse-proxy-support capability as specified by the REQ-PROXY requirements below.

#### Scenario: reverse-proxy-support requirements apply
- **WHEN** the reverse-proxy-support capability is exercised
- **THEN** the system MUST satisfy the REQ-PROXY requirements defined in this group

---

### Requirement: REQ-PROXY-001 — Reverse proxy base URL configuration
The system SHALL support deployment behind HTTP reverse proxies by respecting Nextcloud's `overwrite.cli.url`, `overwrite.protocol`, and `overwrite.webroot` configuration keys. All API URLs, CalDAV calendar URLs, and Talk deep-links generated by Decidiq SHALL use the configured base URL rather than auto-detected server hostname. An admin settings field (Public base URL, app config `public_base_url`) SHALL allow overriding the effective base URL from the Decidiq admin panel; it wins over `overwrite.cli.url` for the health check's `baseUrl` and the CORS origin.

#### Scenario: API URLs use configured base URL
- **GIVEN** Nextcloud is configured with `overwrite.cli.url = "https://gemeente.amsterdam.nl/intranet"`
- **WHEN** the health check endpoint is called
- **THEN** the `baseUrl` field SHALL return `"https://gemeente.amsterdam.nl/intranet"`

@e2e exclude server configuration read by an API endpoint, no screen: covered by tests/Unit/Service/PublicBaseUrlTest.php::testHealthAndCorsFollowTheConfiguredBaseUrl (phpunit), which sets overwrite.cli.url to https://gemeente.amsterdam.nl/intranet and asserts the health baseUrl

#### Scenario: CalDAV URLs use overridden base URL
- **WHEN** a meeting's VEVENT is read from the calendar or the feed
- **THEN** its `URL` SHALL be absolute and use the instance's public address (Nextcloud's `overwritehost`, `overwriteprotocol` and `overwrite.cli.url`)

#### Scenario: Reverse proxy with HTTPS terminates correctly
- **GIVEN** Nextcloud configured with `overwrite.protocol = "https"` and `overwrite.cli.url = "https://raad.gemeente.nl"`
- **WHEN** the REST API is accessed via HTTP internally (behind the proxy)
- **THEN** API response links SHALL use `https://raad.gemeente.nl/...`

---

### Requirement: REQ-PROXY-002 — CORS allowed origins include reverse proxy domain
The system SHALL configure CORS `Access-Control-Allow-Origin` to include the domain from `overwrite.cli.url` when set. Direct server hostname SHALL NOT be exposed in CORS headers when a proxy override is configured.

#### Scenario: CORS origin uses overridden domain
- **GIVEN** `overwrite.cli.url = "https://raad.gemeente.nl"`
- **WHEN** a browser CORS preflight is received from `https://raad.gemeente.nl`
- **THEN** `Access-Control-Allow-Origin: https://raad.gemeente.nl` SHALL be returned

@e2e exclude a response header, not a page: covered by tests/Unit/Service/PublicBaseUrlTest.php::testHealthAndCorsFollowTheConfiguredBaseUrl (phpunit), which asserts Access-Control-Allow-Origin is the origin of the configured base URL (and of the admin override)

---

### Capability: ori-compatibility

The system MUST provide the ori-compatibility capability as specified by the REQ-ORI requirements below.

#### Scenario: ori-compatibility requirements apply
- **WHEN** the ori-compatibility capability is exercised
- **THEN** the system MUST satisfy the REQ-ORI requirements defined in this group

---

### Requirement: REQ-ORI-001 — ORI API 1.4 organization endpoint
The system SHALL expose `GET /api/ori/v1/organizations` and `GET /api/ori/v1/organizations/{id}` serializing GovernanceBody as ORI Organization in JSON-LD format per ORI API 1.4 specification.

**ORI field mapping (GovernanceBody → ORI Organization):**

| ORI field | Decidiq field | Notes |
|---|---|---|
| `@type` | — | `"Organization"` |
| `@context` | — | ORI context URL |
| `id` | `GovernanceBody.uuid` | |
| `name` | `GovernanceBody.name` | |
| `classification` | `GovernanceBody.bodyType` | |
| `identifiers` | — | OIN if available |
| `memberships` | linked Membership objects | |

#### Scenario: ORI organizations endpoint returns JSON-LD

@e2e exclude a public API answer with no screen; proven by tests/Unit/Controller/OriControllerTest.php (testOriOrganizationsEndpointReturnsJsonLd: application/ld+json, @context on the list and on each item, @type Organization with id and name) (phpunit)

- **WHEN** `GET /api/ori/v1/organizations` is requested
- **THEN** the response SHALL include `@context`, `@type: "Organization"`, and ORI-specified fields for each GovernanceBody
- **THEN** the `Content-Type` header SHALL be `application/ld+json`

#### Scenario: ORI organization includes membership count
- **WHEN** `GET /api/ori/v1/organizations/{id}` is requested
- **THEN** the response SHALL include a `memberships` array with current active memberships

---

### Requirement: REQ-ORI-002 — ORI API 1.4 person and membership endpoints
The system SHALL expose `GET /api/ori/v1/persons` and `GET /api/ori/v1/memberships` serializing Person and Membership entities per ORI API 1.4. Person responses SHALL include linked ContactDetail records.

**ORI field mapping (Person → ORI Person):**

| ORI field | Decidiq field |
|---|---|
| `@type` | `"Person"` |
| `id` | `Person.uuid` |
| `name` | `Person.name` |
| `email` | `Person.email` |
| `memberships` | linked Membership UUIDs |

#### Scenario: ORI persons returns all active persons
- **WHEN** `GET /api/ori/v1/persons` is requested
- **THEN** the response SHALL contain all Person objects with ORI-compliant field mapping

---

### Requirement: REQ-ORI-003 — ORI API 1.4 event endpoints (meetings)
The system SHALL expose `GET /api/ori/v1/events` and `GET /api/ori/v1/events/{id}` serializing Meeting as ORI Event. Meetings SHALL be read from OpenRegister (CalDAV as sync target only). The endpoint SHALL support filtering by `organization_id` and `start_date`.

**ORI field mapping (Meeting → ORI Event):**

| ORI field | Decidiq field | Akoma Ntoso equivalent |
|---|---|---|
| `@type` | — | `"Event"` / `FRBRdate` |
| `id` | `Meeting.uuid` | |
| `name` | `Meeting.title` | `FRBRname` |
| `start_date` | `Meeting.scheduledDate` | `FRBRdate` |
| `end_date` | `Meeting.endDate` | |
| `location` | `Meeting.location` | |
| `classification` | `Meeting.meetingType` | |
| `status` | `Meeting.lifecycle` | |
| `organization` | linked GovernanceBody | `FRBRauthor` |
| `agenda` | linked AgendaItem objects | |

#### Scenario: ORI events endpoint filtered by organization
- **WHEN** `GET /api/ori/v1/events?organization_id={uuid}` is requested
- **THEN** only Meetings linked to that GovernanceBody SHALL be returned

#### Scenario: ORI event includes agenda items
- **WHEN** `GET /api/ori/v1/events/{id}` is requested
- **THEN** the `agenda` field SHALL contain an array of linked AgendaItem summaries

---

### Requirement: REQ-ORI-004 — ORI API 1.4 motion, vote, and minutes endpoints
The system SHALL expose ORI API 1.4 endpoints for legislative actions:
- `GET /api/ori/v1/motions` → Motion as ORI Motion (Akoma Ntoso: `<act>`)
- `GET /api/ori/v1/agendaitems` → AgendaItem as ORI AgendaItem
- `GET /api/ori/v1/voteevents` → VotingRound as ORI VoteEvent
- `GET /api/ori/v1/votes` → Vote as ORI Vote
- `GET /api/ori/v1/reports` → Minutes as ORI Report (Akoma Ntoso: `<debate>`)
- `GET /api/ori/v1/amendments` → Amendment as ORI Amendment

**Motion → ORI Motion field mapping (Akoma Ntoso `<act>` overlay):**

| ORI field | Decidiq field | Akoma Ntoso |
|---|---|---|
| `id` | `Motion.uuid` | `FRBRuri` |
| `name` | `Motion.title` | `FRBRname` |
| `text` | `Motion.text` | `<body>` |
| `classification` | `Motion.motionType` | |
| `creator` | `Motion.proposer` | `FRBRauthor` |
| `date_submitted` | `Motion.submittedAt` | `FRBRdate` |
| `vote_events` | linked VotingRound UUIDs | |

#### Scenario: ORI motions returns adopted motions
- **WHEN** `GET /api/ori/v1/motions?status=adopted` is requested
- **THEN** only Motions with `lifecycle = "adopted"` SHALL be returned in ORI format

#### Scenario: ORI voteevents returns vote totals
- **WHEN** `GET /api/ori/v1/voteevents/{id}` is requested
- **THEN** the response SHALL include `votes_for`, `votes_against`, `votes_abstain`, and `result` fields

### Requirement: Records can be created and changed through the REST API

An authorised external client SHALL be able to create and change decidiq records through a REST API, with the same validation and access rights as the app itself. The objects API of OpenRegister serves every decidiq schema for this; the versioned decidiq API serves reads.

#### Scenario: A client creates a meeting

- **GIVEN** a client authenticated as a user who may create meetings
- **WHEN** it sends a POST with a new meeting to the objects endpoint of the decidiq register's meeting schema
- **THEN** the meeting is created and returned with its id
- **AND** a later GET on that id returns the meeting

#### Scenario: A client without the right is refused

- **WHEN** a client authenticated as a user without write access sends the same POST
- **THEN** the request is refused and no meeting is created
