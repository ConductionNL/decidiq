# planning-cycle Specification

## Purpose
A yearly planning and control cycle made from a template gets its steps, with dates in the cycle year, and the cycle page lists them in order with an overdue marker.

## Requirements

### Requirement: REQ-PCG-001 A cycle made from a template gets its steps

Creating a planning cycle with a template SHALL create its steps in order with dates in the cycle year, once.

#### Scenario: cycle 2027 from the municipal template
@e2e exclude the steps the listener writes, which the cycle page lists as plain rows; proven by tests/Unit/Listener/PlanningCycleCreatedListenerTest.php (testCycle2027FromTheMunicipalTemplateGetsItsStepsInOrder: one step per template step, sequence 1..n in template order, 2027 deadlines, each valid against planning-cycle-step) (phpunit)
- GIVEN the template holds kadernota, begroting and jaarrekening
- WHEN the controller creates cycle 2027 with that template
- THEN the cycle page lists the three steps in that order with 2027 deadlines

#### Scenario: an overdue step is marked
@e2e exclude the marker is computed from the step's deadline and status by src/utils/planningCycleSteps.js and rendered as a badge by the Steps widget; proven by tests/vitest/planningCycleSteps.spec.js (a passed deadline on a step that is not done is overdue; adopted, completed, future and missing deadlines are not; the cycle page declares the Steps widget) (vitest)
- GIVEN the begroting step deadline has passed and it is not done
- WHEN the controller opens the cycle page
- THEN the step shows Overdue

