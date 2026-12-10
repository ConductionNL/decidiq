## ADDED Requirements

### Requirement: REQ-DCDH-011 — A decision template carries its decisions' kind and default lifecycle domain

A DecisionTemplate MAY carry a `kind` (proposal, advice or decision); its `context` names the lifecycle domain it is meant for. The decision leaf MUST group a decision by its template's `kind` when the template carries one, and by the shipped grouping of its `decisionType` otherwise. The lifecycle MUST use the governance body's `domain`; only when the body is readable and names no domain MUST it use the template's `context`. A body or template that cannot be read MUST keep the restricted policy.

#### Scenario: an added type is grouped by its template

- GIVEN the admin added the decision type "zienswijze" and a template "Zienswijze aan de raad" with kind advice
- WHEN a decision of that template is shown in the decision leaf
- THEN it is listed under Adviezen

#### Scenario: a silent body takes the template's domain

- GIVEN the Commissie Ruimte has no domain and the decision's template has context legislative
- WHEN the decision's lifecycle resolves its domain
- THEN the domain is legislative

#### Scenario: an unreadable body stays restricted

- GIVEN the caller cannot read the decision's governance body
- WHEN the decision's lifecycle resolves its domain
- THEN the domain is restricted, whatever the template says
