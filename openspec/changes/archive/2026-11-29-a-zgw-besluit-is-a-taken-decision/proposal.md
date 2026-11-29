# A ZGW besluit is a taken decision

## Why

dossiq's BRC (the VNG Besluiten API) writes new besluiten into this register through the decision
seam (`DecisionRequestedEvent`, dossiq change `brc-writes-new-besluiten-to-decidiq`). Three things on
this side made every such write fail or arrive wrong (dossiq design note, dossiq#7184):

1. `DecisionRequestedListener` forwards only `title`, `text`, `decisionDate` and `outcome`, so the
   BRC fields (besluittype, dates, RSIN, bestuursorgaan, explanation) are dropped.
2. A ZGW besluittype is a ZTC reference, not a slug of the `decision_types` vocabulary, so
   `createDecision()` refuses every BRC create.
3. `createDecision()` writes `lifecycle: draft`, but a ZGW besluit has already been taken.

Decision (FINISH-ORDER.md DECISIONS, 29 Nov 2026, "where the ZGW besluittype lives", option (a)):
one vocabulary entry for a ZGW besluit plus a `besluittype` property; the listener forwards a
record block and the service writes it as a taken decision.

## What changes

- The vocabulary gains `zgw-besluit`: in the shipped seed, and once on upgrade for an instance that
  already stores a vocabulary (an administrator who removes it afterwards keeps that removal).
- `Decision` gains `besluittype`, the ZTC besluittype reference, in a `register.d` fragment.
- `DecisionRequestedListener` forwards the payload's `record` block.
- `createDecision()` writes the record's BRC fields and, for a record, the lifecycle of a taken
  decision (`decided`); a record without a decision date is refused, since a taken decision
  carries its date.

## Not in this change

dossiq's side (BrcController through the seam, reading both stores, correcting
`BesluitMigrationService` to write `decisionType: zgw-besluit` and the ZTC reference in
`besluittype`) is dossiq's `brc-writes-new-besluiten-to-decidiq`.
