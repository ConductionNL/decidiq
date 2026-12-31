# shared-governance-bodies Specification

## Purpose
The secretary of a shared body, such as a joint arrangement of municipalities, keeps the organisations that take part in it, with their seats and voting weight, and sees how many seats each fills.

## Requirements

### Requirement: REQ-SGBP-001 The secretary keeps the participations of a shared body

The shared body page SHALL let the secretary add, edit and end a participation and SHALL show seats and filled seats per organisation.

#### Scenario: adding a participating municipality
@e2e exclude the participations widget is drawn by the shared body page, which no test renders; proven in part by tests/vitest/bodyParticipations.spec.js (the widget lists Gemeente Oss with 2 seats, 0 filled, and the schema accepts the payload) (vitest)
- GIVEN secretary Anna on the page of the shared body Veiligheidsregio
- WHEN she adds Gemeente Oss with 2 seats and weight 3
- THEN the widget lists Gemeente Oss, 2 seats, 0 filled

#### Scenario: a member fills a seat
@e2e exclude the seat count is drawn by the shared body page, which no test renders; proven in part by tests/vitest/bodyParticipations.spec.js (the widget reads 1 of 2 seats filled for Gemeente Oss) (vitest)
- GIVEN Gemeente Oss takes part with 2 seats
- WHEN Anna adds Pieter as member on behalf of Gemeente Oss
- THEN the widget reads 1 of 2 seats filled for Gemeente Oss
