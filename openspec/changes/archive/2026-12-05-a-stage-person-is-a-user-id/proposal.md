# A stage's person is a user id

## Why

`DecisionStage.assignedPerson` was declared `format: uuid` with `$ref: Person`, but every part of
the approval runtime writes and compares a Nextcloud user id there: `ApprovalRouteStepMapper`
copies a person step's `actor`, the manager resolver writes the manager's uid,
`ApprovalStageGuard` and `ApprovalStageTaskProjector` match it against the acting user, and the
route tab and dossiq's Parafen card read display names by uid. OpenRegister therefore refused
instantiating any route whose step names a person ('should match format uuid'), found live by
helper-dossiq-4 on 5 Dec 2026 (decidiq development 945b876). It blocks dossiq's DqNota paraaf
buttons, and the municipality profile's stage (`"assignedPerson": "wieteke-doornbos"`) could
not import either.

## What changes

- `assignedPerson` on `DecisionStage` is a plain string holding the user id (base schema and the
  mock register; a fragment cannot drop keys).
- `register.d/99-a-stage-person-is-a-user-id.json` lifts the merged DecisionStage version to
  1.7.0. It sorts after every earlier DecisionStage fragment, so installed registers re-import.
- The Zuiddrecht example set names its two person stages by `{{cast:<who>.uid}}` instead of the
  Person object id, so the guard recognises Anouk and Pieter.
- decision-route's requirement "Polymorphic decision-maker assignment" says what the person
  reference holds.

## Not in this change

The director's rights on `DecisionStage` for the ministry demo (OpenRegister RBAC refused
annemiek.vos updating the stage) are set data, not this schema.
