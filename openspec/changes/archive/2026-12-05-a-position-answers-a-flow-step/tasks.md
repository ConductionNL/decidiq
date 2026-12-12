# Tasks: a-position-answers-a-flow-step

- [x] 1 `lib/Flow/PositionPrincipalResolver.php`: holds running on the day, membership, person, `nextcloudUserId`.
- [x] 2 `lib/Flow/DecidiqPrincipalResolverListener.php`, registered in `FlowNodeRegistrar`; a claimed type is left to
      its owner.
- [x] 3 Tests: `tests/Unit/Flow/PositionPrincipalResolverTest.php` (6), `FlowNodeRegistrarTest` (the third
      registration); stubs of the two OpenRegister types in `tests/Stubs/Service/Flow/Principal`, scanned by phpstan.
