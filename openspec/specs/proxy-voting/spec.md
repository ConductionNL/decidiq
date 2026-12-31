---
status: done
---

# proxy-voting Specification

## Purpose
Allows an active participant to delegate their voting right (volmacht) for a specific voting round to another active member of the same governance body, with the delegate's vote then cast on both their own and the delegator's behalf. The capability enforces at most one proxy per delegate per round, permits revocation only before the round opens, restricts delegation to eligible members (excluding observers and guests), and clearly identifies proxy votes in the audit trail and non-secret result breakdowns.

## Requirements

### Requirement: REQ-PRX-001 Participant can delegate voting right to another Participant
The app SHALL allow an active Participant to delegate their voting right (volmacht) for a specific VotingRound to another active Participant in the same GovernanceBody. The delegation SHALL be stored as an OpenRegister relation `delegator` from Vote → Participant (proxy giver) and the Vote SHALL have `isProxy: true`.

#### Scenario: Participant grants proxy before round opens

@e2e exclude a service write and a notification with no screen of their own; proven by tests/Unit/Service/ProxyDelegationServiceEdgesTest.php (testAGrantBeforeTheRoundOpensIsStoredOnTheRoundAndTellsTheDelegate: one Proxy note from A to B for that round is added beside the round's other notes, and B's account gets the proxy_granted notification for that round) (phpunit)

- **GIVEN** a VotingRound that has not yet opened
- **WHEN** Participant A uses "Grant proxy" (Volmacht verlenen) and names Participant B
- **THEN** a `Proxy` note from Participant A to Participant B for the VotingRound is stored on the round, and Participant B receives a notification "You received a proxy to vote for another member" (nl: "U hebt een volmacht gekregen om voor een ander lid te stemmen") that points at that round

#### Scenario: Proxy vote is cast by the delegate

@e2e exclude covered in part, and the spec has drifted: a cast is one ballot, not two. The holder casts their own vote first and then each held proxy as a separate cast (tests/vitest/proxyVoting.spec.js > 'offers the user\'s own vote first' and 'then each proxy not yet used' (vitest)), and a proxy ballot is stored with isProxy and the value as cast (tests/Unit/Service/VotingServiceDelegationGateTest.php::testFormalProxyGrantIsUntouchedByTheGate (phpunit)); the relation to the delegator and the skip for a delegator who already voted are not asserted

- **GIVEN** a VotingRound where Participant B holds a proxy from Participant A
- **WHEN** Participant B casts a vote "Voor"
- **THEN** `VotingService::castVote()` creates TWO Vote objects: one for Participant B (`isProxy: false`) and one for Participant A (`isProxy: true`, `value: "for"`, with relation `delegator` → Participant A) — unless Participant A has already voted directly

---

### Requirement: REQ-PRX-002 Each Participant may hold at most one proxy per VotingRound
The app SHALL enforce that a Participant can hold a maximum of one proxy delegation per VotingRound. Attempting to accept a second proxy SHALL be rejected with a clear error message.

#### Scenario: Participant already holds a proxy — second delegation rejected

@e2e exclude covered in part, and the spec has drifted: the cap is configurable and defaults to 2, not 1, and a grant over the cap is refused with "Maximum number of proxies reached: this participant already holds 2 of the 2 allowed proxies." and nothing is stored (tests/Unit/Service/ProxyDelegationServiceTest.php::testGrantProxyRefusedWhenHolderReachedDefaultCap (phpunit)); the one-proxy limit and the Dutch 400 message are not asserted

- **GIVEN** Participant B already holds a proxy from Participant A in a VotingRound
- **WHEN** Participant C also tries to delegate to Participant B in the same VotingRound
- **THEN** `VotingService::castVote()` returns `400 Bad Request` with message "Een lid kan maximaal één volmacht ontvangen per stemronde" and Participant C's delegation is not stored

---

### Requirement: REQ-PRX-003 Proxy delegation is revocable before the VotingRound opens
The app SHALL allow the delegating Participant to revoke their proxy delegation before the VotingRound is opened by the chair. After the round opens, revocation is no longer possible.

#### Scenario: Participant revokes proxy before round opens

@e2e exclude a service step with a notice, no screen of its own; proven by tests/Unit/Service/ProxyDelegationServiceEdgesTest.php (testRevokeRemovesOnlyTheRevokersProxies, testRevokeTellsTheHolderTheProxyWasRevoked) (phpunit)

- **GIVEN** Participant A has delegated to Participant B and the VotingRound has not yet opened (`openedAt` is null)
- **WHEN** Participant A clicks "Volmacht intrekken"
- **THEN** the proxy relation is removed, Participant B receives the notification "A proxy you held to vote for another member was revoked" (nl: "Een volmacht die je had om voor een ander lid te stemmen is ingetrokken"), and Participant B's vote count no longer includes A's proxy

#### Scenario: Revocation blocked after round opens

@e2e exclude a service refusal; proven by tests/Unit/Service/ProxyDelegationServiceTest.php (testRevokeProxyRefusedOnOpenedRound: refused, nothing saved; the message is translated per reader) (phpunit)

- **GIVEN** a VotingRound with `openedAt` set (round is open)
- **WHEN** Participant A tries to revoke the proxy
- **THEN** the system returns an error "Volmacht kan niet worden ingetrokken na opening van de stemronde"

---

### Requirement: REQ-PRX-004 Proxy votes are identified in the audit trail and result display
The app SHALL clearly identify proxy votes in the audit trail and, for non-secret ballots, in the vote result breakdown. The delegating Participant's name SHALL be visible alongside the proxy flag.

#### Scenario: Audit trail shows proxy vote

@e2e exclude not built: casting a vote writes no activity entry, so there is no "Stem uitgebracht door [B] namens [A] (volmacht)" line to assert

- **GIVEN** a Vote with `isProxy: true` and a `delegator` relation to Participant A
- **WHEN** an auditor views the VotingRound audit trail
- **THEN** the Activity entry shows "Stem uitgebracht door [B] namens [A] (volmacht) — Voor"

#### Scenario: Result breakdown shows proxy flag

@e2e exclude covered in part: the breakdown lists the member the proxy ballot counts for with the delegate as castBy and counts it under the member's faction (tests/Unit/Service/VoteBreakdownServiceTest.php::testAProxyVoteCountsForTheMemberItWasCastFor (phpunit)); the "(volmacht van [A])" label is not built, so no screen text is asserted

- **GIVEN** a closed non-secret VotingRound with proxy votes present
- **WHEN** the chair views the detailed result breakdown
- **THEN** proxy votes are marked with "(volmacht van [A])" next to the delegate's name in the participant vote list

---

### Requirement: REQ-PRX-005 Proxy voting is limited to GovernanceBody members only
The app SHALL prevent delegation to or from users who are not active Participants in the same GovernanceBody as the meeting. Observer and guest roles may NOT receive proxy delegations.

#### Scenario: Observer cannot receive a proxy

@e2e exclude a service refusal with no screen of its own; proven by tests/Unit/Service/ProxyDelegationServiceTest.php (testGrantProxyRejectsObserverRole: the grant is refused naming the observer role and nothing is saved) (phpunit)

- **GIVEN** a Participant with role `observer` in a GovernanceBody
- **WHEN** another Participant tries to delegate a proxy to the observer
- **THEN** the grant is refused with "A participant with the role 'observer' cannot receive a proxy." (nl: "Een deelnemer met de rol 'observer' kan geen volmacht ontvangen.") and no proxy is stored

#### Scenario: Guest cannot grant a proxy

@e2e exclude spec drift: the voting panel shows the "Grant proxy" button to every user and leaves the refusal to the backend, so the guest does not lose the action in the UI; the backend refusal is asserted for the observer role only (tests/Unit/Service/ProxyDelegationServiceTest.php::testGrantProxyRejectsObserverRole (phpunit)), not for a guest

- **GIVEN** a user with role `guest`
- **WHEN** the user opens the voting panel
- **THEN** the "Volmacht verlenen" action is not visible or accessible
