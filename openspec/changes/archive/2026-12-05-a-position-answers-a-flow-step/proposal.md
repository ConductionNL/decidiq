# A position answers a flow step

## Why
OpenRegister's flow engine reads a step's performer as a typed reference `{type, id}` and asks the app that owns a type
to resolve it (OpenRegister change flow-typed-principals). Task 8.1 there: decidiq contributes `position`, because only
decidiq knows who holds a position on a governance body today.

## What changes
- `PositionPrincipalResolver` resolves `{type: 'position', id}` to the Nextcloud users whose position hold on that
  position runs today, through membership and person.
- `DecidiqPrincipalResolverListener` registers it on `RegisterPrincipalResolversEvent` from `FlowNodeRegistrar`, by
  name and guarded, so an engine without principal resolvers offers no `position` type.
