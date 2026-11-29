---
kind: code
---

# Proposal: ori-anonymous-visibility

## Summary

Say, and serve, what an anonymous caller of the ORI API sees for meetings, agenda items and governance bodies. Today `OriController` gates `events` (Meeting), `agendaitems` (AgendaItem) and `organizations` (GovernanceBody) on `lifecycle=published`. Meeting's lifecycle is `draft`..`closed`/`cancelled` with no `published`, and AgendaItem and GovernanceBody have no lifecycle, so all three collections list nothing and every id answers 404. REQ-ORI-005 says the event endpoint is public but not which meetings.

## Decision

Ruben's coordinator, 29 Nov 2026 (FINISH-ORDER.md DECISIONS, decidiq ORI API anonymous visibility, option (a)):

- events: a Meeting with `isPublic: true` and lifecycle `scheduled`, `opened`, `paused`, `adjourned` or `closed` (never `draft` or `cancelled`);
- agendaitems: an AgendaItem with `public` not `false` and `confidentiality` `public` or unset, of such a meeting;
- organizations: every governance body (public reference data, like memberships).

## Affected Projects

- [x] Project: `decidiq`. `OriController` and a new pure `OriMeetingVisibility` rule; spec ori-api gains REQ-ORI-008.

## Scope

In scope: the list and item endpoints of the three resources, the same predicate on both so they cannot drift. Out of scope: other ORI resources (unchanged), a property allowlist on the serialized Meeting or AgendaItem.
