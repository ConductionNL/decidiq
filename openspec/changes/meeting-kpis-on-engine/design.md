# Design: meeting and integrity KPIs on the report engine

## Inventory of what the cards count today

| Card (manifest id) | Component | Source objects | Counts |
|---|---|---|---|
| `active-decisions` | ActiveDecisionsKpiWidget | Decision | `outcome` empty or null |
| `upcoming-meetings-kpi` | UpcomingMeetingsKpiWidget | Meeting | `scheduledDate >= now` |
| `overdue-actions-kpi` | OverdueActionsKpiWidget | ActionItem | `taskStatus` not in `completed`, `cancelled`, and `dueDate < now` |
| overdue planned agenda | OverduePlannedAgendaKpiWidget | PlannedAgendaItem | lifecycle `planned` or `postponed`, not realised (no `realisedAgendaItem`, no `realisedDecision`), last day of `plannedPeriod` (`YYYY-Qn` or `YYYY-MM`) before today |
| overdue reviews | OverdueReviewsKpiWidget | AncillaryPosition | open, not ended, `reviewedAt` more than 365 days ago (`overdueReviewsRoute()` already states it as `reviewedAt[lt]=@today-365d`) |
| `pending-votes-kpi` | PendingVotesKpiWidget | VotingRound, Vote, Participant | open rounds where the signed-in user's participant has no vote, with `votingDeadline` inside the dashboard's date range |

## Decisions

1. **One template, one section per card.** The cards share a period and a reader, so one template keeps them together and the engine's 60-second json cache serves the whole dashboard from one count per reader.
2. **Counts the engine states as filters.** Active decisions, upcoming meetings, overdue actions and overdue reviews are plain filtered counts with a relative date (`@now`, `@today-365d`).
3. **Overdue planned agenda.** "Last day of the planned period" is not a field. The planned item gets a stored `plannedPeriodEnd` date, set when the item is saved, so the engine filters `plannedPeriodEnd < @today`. If the register cannot carry it, this card is a named deliberate difference: overdue from the first day after the period's last month, counted on the period text.
4. **Pending votes is per reader.** "Rounds this user has not voted in" needs the engine's relation-path condition (ConductionNL/openregister#17167, merged) negated: open rounds with no Vote whose participant is the reader's. If the engine has no negated relation condition yet, this card stays on the client in this change, and the gap is filed as an engine story.

## Open points for the build

- Confirm the template configuration key the engine reads from an app register (see hermiq `literacy-report-on-engine` and pipelinq#5722 for shipped examples).
- The parity fixture is a JSON fixture used by both the old helpers (vitest) and the template render (PHPUnit against the engine stubs, as hermiq's `EngineFiguresTest` does).

## Built so far

The template `meeting-kpis` is in `components.objects` of `lib/Settings/decidesk_register.json` (register 0.17.0), with a required `date` parameter `today` that the widget passes. Its first three sections:

- `active-decisions`: Decision with `outcome` empty.
- `upcoming-meetings`: Meeting with `scheduledDate >= today`.
- `overdue-actions`: ActionItem with `dueDate < today` and `taskStatus` in `open`, `in-progress` or `overdue`. The schema's enum has no `cancelled`, so this matches the old "not completed or cancelled" for every stored value. **Deliberate difference:** an item with no `taskStatus` at all counted as open in the old helper, and the engine's `in` leaves it out. The parity test pins this.

Still to come: `overdue-planned-agenda` (point 3), `pending-votes` (point 4), and `overdue-reviews`. "Reviewed more than 12 months ago, or declared more than 12 months ago when never reviewed, or neither date set, and not ended" is an OR across two fields. The engine's filters are AND, so it needs three sections added up through an expression section (`docs/Features/report-template-expressions.md` in OpenRegister), or one stored `lastReviewedAt`.

### Overdue reviews and the engine's conditions

ConductionNL/openregister#21335 (story openregister#17163, approved, not merged yet) gives a section a `condition` with `OR`, `IS NULL` and `TODAY`. Overdue reviews then reads:

```
lifecycle != 'ended' AND ((reviewedAt IS NULL AND declaredAt IS NULL) OR reviewedAt < CUTOFF OR (reviewedAt IS NULL AND declaredAt < CUTOFF))
```

A condition cannot shift `TODAY` by 12 months, so CUTOFF has to be a template parameter (`reviewCutoff`, a date the widget passes as today minus 12 months), if a condition may name a parameter. If it may not, the engine needs a date offset in conditions (`TODAY - P12M`), and that is an engine story in openregister. Once #21335 merges, the three plain sections can also drop the `today` parameter and use `TODAY`.

### Wiring the cards (task 4)

nextcloud-vue's `CnStatsBlockWidget` reads an entry from `endpointSource` plus `valueField` (a dot-path). Entries with the same request share one response (`fetchSharedResponse`). So every card asks for the whole template once, without `section`:

```json
"endpointSource": {
  "url": "/apps/openregister/api/reports/generate",
  "method": "POST",
  "params": { "templateId": "meeting-kpis", "format": "json", "parameters": { "today": "@today" } },
  "responsePath": "sections"
}
```

Each card then picks its own section by position, for example `"valueField": "0.groups.0.value"` for `active-decisions`. That is one count per reader per minute for the whole row, through the engine's json cache. The cards keep the data-testids the dashboard e2e asserts (`active-decisions-kpi`, `upcoming-meetings-kpi`, `overdue-actions-kpi`). `@today-365d` exists as a token for the overdue-reviews cutoff.

### Overdue reviews, built

The section `overdue-reviews` is a `metric` section on `ancillary-position` with `lifecycle` in `reported`, `public` or `internal` (the states the old widget fetched) and the condition

```
(reviewedAt IS NULL AND declaredAt IS NULL) OR reviewedAt < NOW - 8760h OR (reviewedAt IS NULL AND declaredAt < NOW - 8760h)
```

A condition cannot name a template parameter, and `TODAY` takes no offset, but `NOW` takes an hour offset, so the cutoff is 8760 hours (365 days). **Deliberate difference:** the old helper went back 12 calendar months, so a review exactly on the boundary can count one day differently in a leap year. The parity test pins the condition text and checks its reading against `isReviewOverdue` on a fixture. Its card reads section 3, `3.groups.0.value`, and keeps the old deep link to the ancillary positions.

### Pending votes stays on the client

The engine's conditions know neither the reader nor the absence of a related object, so "open rounds the reader has not voted in" cannot be a section yet. Per decision 4 this card stays client-side in this change; the engine gap is ConductionNL/openregister#22077.

### Overdue planned agenda: what blocks the stored period end

Decision 3 stores `plannedPeriodEnd` through an OpenRegister materialised calculation (`x-openregister-calculations`), so no decidiq code writes it. The calculation operators (`GET /api/schemas/calculation-operators`) have `concat` and `dateAdd` but no substring. A month period works (`concat(plannedPeriod, "-01")`, plus one month, minus one day), but a quarter period such as `2026-Q3` cannot be turned into its last day. The next step is either a `substr` (or period-end) operator in OpenRegister's calculation catalogue, or the named difference in decision 3.

### Overdue planned agenda stays on the client in this change (30 Dec 2026)

Decision taken: this change ships the named difference, not a new calculation operator. The overdue planned agenda card keeps `OverduePlannedAgendaKpiWidget` and its client-side period rule, the same way pending votes does under decision 4. Both cards move to the template in a follow-up once OpenRegister can express them: a period-end (or substring) calculation operator for this card, and ConductionNL/openregister#22077 for pending votes. The other four cards read the template, and their components are removed.

### Pending votes moves to the template (1 Jan 2027)

OpenRegister's report conditions now know the reader (`ME`, openregister#23591) and the absence of a related object (`NOT EXISTS`, openregister#23615), so decision 4 can be met. The section `pending-votes` counts voting rounds with `openedAt IS NOT NULL AND closedAt IS NULL AND NOT EXISTS vote(votingRound = id AND participant.nextcloudUserId = ME)`. Three deliberate differences from `PendingVotesKpiWidget`, pinned by the parity test:

- A reader without a participant record counts every open round; the widget showed 0 for them. The engine treats "no participant" as "voted in no round".
- A round that only carries an older `lifecycle: open` and no `openedAt` is not counted.
- The dashboard's date window on `votingDeadline` is not applied by the section.
