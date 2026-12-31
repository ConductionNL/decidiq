---
status: done
status-note: completed 2026-06-12 via user-settings-v1 — all 4 requirements built (personal settings panel + SPA page + dialog, preference-aware notification dispatch, absence delegation with proxy-voting gate, communication preferences).
---

# User Settings Specification

## Purpose

User settings allow individual Decidiq users to configure their personal preferences for notifications, display, and participation. These settings control how and when users receive alerts about meetings, votes, and decisions, as well as display preferences for the dashboard and meeting interface.

**Standards**: Nextcloud Settings API (`OCP\Settings\ISettings`), Nextcloud Notification API
**Feature tier**: MVP
## Requirements

---

### Requirement: Notification Preferences

The system MUST allow users to configure their notification preferences for Decidiq events. Users MUST be able to enable or disable notifications per event type and choose delivery channels (Nextcloud notification, email, or both).

**Feature tier**: MVP

#### Scenario: Configure vote notification preferences

- GIVEN a user in their Decidiq personal settings
- WHEN they enable "Pending vote" notifications via both Nextcloud notification and email
- THEN the user MUST receive a Nextcloud notification AND an email when a new vote is initiated in their body
- AND the notification MUST include the decision title, body, and voting deadline

#### Scenario: Disable meeting reminder notifications

- GIVEN a user who prefers to use their calendar for reminders
- WHEN they disable "Meeting reminder" notifications
- THEN the user MUST NOT receive Decidiq meeting reminders
- AND calendar events (if synced) MUST still have their own reminders

#### Scenario: Configure notification timing for meeting reminders
@e2e exclude the reminders are sent by the server at the chosen times; the options and defaults are proven by tests/vitest/userPreferences.spec.js (what a user can choose, as the scenarios name it; defaults) (vitest). The sending at both times is not covered by a test yet.

- GIVEN a user who wants early reminders
- WHEN they set meeting reminder timing to "48 hours before" and "1 hour before"
- THEN the user MUST receive reminders at both configured times
- AND the default MUST be "24 hours before" and "1 hour before"

---

### Requirement: Display Preferences

The system MUST allow users to configure display preferences for the Decidiq interface including: default view (dashboard, meetings, decisions), items per page in list views, date/time format, and preferred language.

**Feature tier**: MVP

#### Scenario: Set default landing page
@e2e exclude the navigation on open is the router's; the landing page options and the default are proven by tests/vitest/userPreferences.spec.js (what a user can choose, as the scenarios name it) (vitest). That opening the app navigates to the chosen page is not covered by a test yet.

- GIVEN a secretary who primarily works with meetings
- WHEN they set their default view to "Meetings"
- THEN opening Decidiq MUST navigate directly to the meetings list instead of the dashboard

#### Scenario: Configure date format preference
@e2e exclude a formatting choice; proven by tests/vitest/userPreferences.spec.js (formatDate formats DD-MM-YYYY and follows the locale by default; what a user can choose, as the scenarios name it) (vitest)

- GIVEN a user who prefers DD-MM-YYYY format
- WHEN they set date format to "DD-MM-YYYY"
- THEN all dates in the Decidiq interface MUST use this format
- AND the default MUST follow the Nextcloud locale setting

---

### Requirement: Delegation and Absence

The system MUST allow users to configure a delegate who receives their notifications and can act on their behalf during a configured absence period. This supports vacation coverage for governance roles.

**Feature tier**: MVP

#### Scenario: Configure absence delegation

- GIVEN a board member going on vacation from 2026-07-01 to 2026-07-14
- WHEN they configure member B as their delegate for that period
- THEN member B MUST receive all of member A's Decidiq notifications during the period
- AND member B MUST be able to view member A's pending votes and action items
- AND the delegation MUST expire automatically on 2026-07-14

#### Scenario: Delegate cannot vote without explicit proxy

@e2e exclude server-side voting guard inside VotingService::castVote; requires a seeded two-member voting round with an active absence delegation, which has no deterministic UI fixture — verified by PHPUnit (VotingServiceDelegationGateTest) and the Newman cast-vote negative request in decidiq-user-settings.postman_collection.json

- GIVEN member B is a delegate for member A during absence
- WHEN member B attempts to cast a vote on member A's behalf
- THEN the system MUST block the vote with a message: "Delegation does not include voting rights. A formal proxy (volmacht) is required for voting."
- AND the system MUST provide a link to the proxy granting process

---

### Requirement: Communication Preferences

The system MUST allow users to set their preferred communication channel for governance matters: email address, phone number for urgent matters, and preferred language for communications.

**Feature tier**: MVP

#### Scenario: Set preferred contact for governance communications

- GIVEN a member with both personal and work email addresses
- WHEN they set their governance communication email to their work address
- THEN all Decidiq-related emails (convocations, minutes, reminders) MUST be sent to the work address
- AND the default MUST be the Nextcloud account email

## User Stories

1. **Member accessing documents and decision history**: As a member, I want to access meeting minutes, financial reports, and decision history through a self-service portal so that I can stay informed about association governance. (Source: intelligence DB #80)

2. **Supervisory board member accessing secure workspace**: As a supervisory board member, I want a secure digital workspace where I can access management reports, governance documents, and communicate with fellow board members between meetings. (Source: intelligence DB #27)

3. **Board member accessing board pack on mobile**: As a supervisory board member, I want to access the board pack on my tablet or smartphone with offline capability, so that I can prepare for meetings while traveling. (Source: intelligence DB #18)

## Acceptance Criteria

- Notification preferences are configurable per event type (vote, meeting, decision, action item)
- Delivery channels (Nextcloud notification, email) are independently toggleable
- Meeting reminder timing is configurable (default: 24h + 1h before)
- Display preferences support default view, items per page, and date format
- Absence delegation notifies the delegate but does not grant voting rights
- Communication preferences allow separate governance email
- Settings use Nextcloud personal settings section via OCP\Settings\ISettings
