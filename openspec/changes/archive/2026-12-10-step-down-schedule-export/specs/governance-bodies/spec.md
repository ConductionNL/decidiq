## ADDED Requirements

### Requirement: REQ-TOS-006 The step-down schedule exports as a dated document

The griffier SHALL be able to export a body's step-down schedule for the chosen window as a PDF. The export MUST take a publication date and MAY take a depublication date, MUST refuse a depublication date before the publication date, and MUST print both dates in the document header. The exported lines MUST equal the lines the schedule shows for that window. The export MUST NOT store a schedule or an export object; the publication and depublication dates exist only on the exported document.

#### Scenario: an export carries its publication dates

- GIVEN the Commissie Ruimte has two terms ending in the next 12 months
- WHEN the griffier exports the schedule with publication date 15 January 2027 and depublication date 31 December 2027
- THEN the PDF header shows both dates
- AND the PDF lists the same two lines in the same order as the schedule

#### Scenario: a depublication date before the publication date is refused

- GIVEN the griffier exports with publication date 15 January 2027
- WHEN the depublication date is 1 January 2027
- THEN the export is refused with a message naming both dates

#### Scenario: an export stores nothing

- GIVEN the griffier exported the schedule
- WHEN the register is searched for a schedule or export object
- THEN none exists
