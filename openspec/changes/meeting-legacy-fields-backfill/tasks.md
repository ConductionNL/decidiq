# Tasks

- [ ] 1. A repair step in `lib/Repair/` that maps the legacy `meetingType` to the body's MeetingType by name (design.md), sets `meetingTypeDeprecated`, and reports moved and remaining counts.
- [ ] 2. The same step backfills `meetingMode` and `location` from `eventAttendanceMode` and `virtualLocation`.
- [ ] 3. PHPUnit for the four scenarios of REQ-CTM-013.
