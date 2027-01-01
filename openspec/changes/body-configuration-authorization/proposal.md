# Only a body's chair, secretary or an admin changes its governance configuration

## Why

`BodyGovernanceConfiguration` has no `authorization` block in any register fragment, so the register baseline applies: any signed-in user may create a body's configuration. Two of its settings decide other people's rights. `agendaSubmission` decides whether members' agenda items skip the chair's review, and `writtenRoundOpeners` decides who may open a written round. A plain member could therefore widen their own rights through OpenRegister's object API.

Source: ConductionNL/decidiq#3754, found while building #3744.

## What changes

- Create, update and delete on `body-governance-configuration` are limited to the administrators, the secretariat and the chair and secretary of the body the configuration names. The body-role match is the same as the AgendaItem `create` rule: a participant row with that role, or an active membership with that role.
- Read and list are limited to the administrators, the secretariat and the members of that body.
- The server keeps reading the configuration with the app's own authority, so the guarded agenda and written-round routes keep working for members.

## Impact

- Capability `generic-body-configuration`: new requirement on who may change a configuration.
- Register: a new fragment `lib/Settings/register.d/999-zzzz-body-configuration-authorization.json`; the schema version moves to 0.6.0 so OpenRegister re-imports it.
- No route or frontend change in this step. Hiding "Set up configuration" from members in the body page's configuration tab follows once that tab (PR #3774) is on main.
