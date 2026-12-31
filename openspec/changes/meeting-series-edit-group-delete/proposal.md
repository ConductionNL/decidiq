# Meeting series: change the pattern, group by series, cancel a whole series

## Why

The meeting-series spec is marked done, but only generating a series (REQ-MSR-001) and editing one instance (REQ-MSR-002) exist. A secretary whose schedule changes has to edit or delete every meeting by hand. Tracked as ConductionNL/decidiq#3307.

## What Changes

- `PUT /api/meetings/{id}/series` changes the pattern of a series: the instances that have not started are replaced by instances on the new pattern; opened, paused, adjourned, closed and cancelled ones, and the template, stay.
- `DELETE /api/meetings/{id}/series` cancels a whole series through each meeting's lifecycle; started and finished meetings stay.
- `GET /api/meeting-series` lists the meetings the caller can read grouped by series, with counts. The spec named `GET /api/meetings?groupBy=series`, but decidiq has no `/api/meetings` list route (meeting CRUD is OpenRegister's object API), so the grouping gets its own route.
- Changing and cancelling are gated to the chair or secretary of the meeting, as the stage buttons are.

## Impact

- New `lib/Service/MeetingSeriesMaintenance.php` and `lib/Controller/MeetingSeriesController.php`; three routes in `appinfo/routes.php`.
- Capability `meeting-series`: REQ-MSR-003, -004 and -005 are reworded to name the routes and gain two scenarios.
