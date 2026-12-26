# Meeting legacy fields backfill

## Why

Meetings made before the configurable meeting types still carry their kind in the legacy `meetingType` list, and their attendance in the deprecated `eventAttendanceMode` and `virtualLocation` fields. Nothing moves those values: no repair step reads them. So an old meeting has no `type`, takes no quorum from a type, and shows no attendance mode or link once the deprecated fields go. REQ-CTM-012 says a schema change moves data, or it is not done.

Source: ConductionNL/decidiq#835, refined into ConductionNL/decidiq#3275.

## What changes

- A repair step gives each meeting without a `type` the MeetingType of its own body whose name matches the legacy value, and reports a count of what moved and what remains.
- The same step fills an empty `meetingMode` and `location` from `eventAttendanceMode` and `virtualLocation`.
- A value a person already set is never overwritten, and a legacy value without a matching type is reported, not guessed.

## Impact

- New: `lib/Repair/BackfillMeetingLegacyFields.php` and a service that walks the meetings.
- `appinfo/info.xml`: the step under post-migration.
- No schema change, so no register version bump.
