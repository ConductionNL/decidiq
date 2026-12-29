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
