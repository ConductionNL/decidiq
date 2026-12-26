# Design

## Decisions

- **Match by name within the meeting's own body.** MeetingType has no key field, and no types are seeded, so the legacy value is matched against the names of the MeetingTypes whose `governanceBody` is the meeting's body: case-insensitive, against the value itself (`committee`) and its English label (`Committee`, `Public hearing`, `General assembly`). Exactly one match moves the meeting. None or more than one leaves `type` empty and is reported with the meeting and the value. Reason: a guessed type would change the meeting's quorum and voting rules silently.
- **`meetingTypeDeprecated` counts what remains.** A meeting left without a type keeps or gets `meetingTypeDeprecated: true`; a moved one gets `false`. The step reports both counts, as REQ-CTM-012 asks, so a run that moved nothing reads as such instead of as success.
- **Attendance.** `schema:OfflineEventAttendanceMode` maps to `in-person`, `schema:OnlineEventAttendanceMode` to `digital`, `schema:MixedEventAttendanceMode` to `hybrid`. `virtualLocation` fills `location` only when `location` is empty.
- **Idempotent.** Only empty target fields are written, so a second run changes nothing.
