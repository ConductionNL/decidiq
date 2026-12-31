# Declarative pages

## Why
Every page in every Conduction app becomes manifest config over shared nextcloud-vue widgets. The moderation queue was a routed `type: "custom"` page, `ModerationQueuePage`, that only wrapped `ConsultationReactionsTab` with a hand-written header.

## What changes
- `ModerationQueue` is a `type: "index"` page over `consultation-reaction`, opened on `moderationStatus=pending`, with Approve and Reject row actions.
- The two row actions open the existing approve and reject dialogs. Rights checks stay in the participation endpoints.
- `ModerationQueuePage` is deleted. `ConsultationReactionsTab` stays, because the consultation detail still mounts it.

## Spec
`Spec: openspec/changes/declarative-pages/specs/p3-citizen-participation/spec.md`
