# Body configuration authorization

## Why
`body-governance-configuration` had no `authorization` block, so OpenRegister's baseline let any signed-in user create or change a body's configuration. `agendaSubmission` decides whether members' agenda items go straight onto the agenda and `writtenRoundOpeners` decides who may open a written round, so a plain member could widen their own rights through the object API.

## What changes
A register fragment gives the schema an authorization block: the administrators, the secretariat and the chair or secretary of the body the row names create, change and delete; members of the body and staff read. The server reads the two settings with the app's own authority, so the guarded routes keep working.

Story: ConductionNL/decidiq#3754.
