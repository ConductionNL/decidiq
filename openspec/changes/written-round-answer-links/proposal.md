# Personal answer links for a written round

## Why

A member asked to confirm a written decision should get there in one tap from their mail or phone. Today the notification for a written round only links to the decision page, no mail is sent, and there is no way in through the portal. Members then search the app for the decision, or do not answer, and a unanimous round fails on silence.

Source: ConductionNL/decidiq#3651, under epic ConductionNL/decidiq#3642. Found in a live test at 8364759.

## What changes

- When a written round opens, each member with a Nextcloud account gets two personal links: an in-app link (the decision page with the answer panel open, sign-in required) and a portal link (a single-member token bound to the round, valid until the deadline).
- Each member gets a Nextcloud notification and a mail that carry their own two links, and no one else's.
- The opener sees both links per member on the decision page, with a copy button.
- Through the portal link a member signs in on the portal with the identity of their own Nextcloud account and answers; decidiq stores the vote against their membership and records "answered through the portal" in the audit trail.
- A link is personal: used by anyone else, or by nobody signed in, it is refused. A link dies with the round.
- A member without a Nextcloud account gets no link and stays refused as REQ-WRS-001 says. The portal link is another way in for an account holder, not a new identity.
- Portal contribution REQ-DKPORT-006 is amended to allow exactly this one member action, `answerWrittenRound`, with its token, field projection and audit rules.

## Impact

- Capability `written-resolution`: new REQ-WRS-008.
- Capability `portal-contribution`: REQ-DKPORT-006 renamed and modified, new REQ-DKPORT-007.
- New token service (derive, verify, expire) reusing the `VoterTokenSecret` pattern; per-member link list on the round.
- Notification and mail per member (mail through Nextcloud's `IMailer`).
- `PortalActions` / `PortalContributionProvider`: the `answerWrittenRound` action, which calls `WrittenRoundAnswerer`.
- `WrittenResolutionTab`: the links block for the opener; the in-app link opens the answer panel.
- Board DcWrittenDecision gains the per-member links block; a portal answer board (for example PtWrittenDecisionAnswer) is drawn before the portaliq story builds the page.
- Depends on #3650 (a closing round decides its decision) for REQ-WRS-008-S8. The portaliq page is a separate cross-repo story under the epic.
- The filinq and eIDAS signing rail is not reused: it signs documents, and #1387 says it fails today.
- Generic: any body with written rounds gets the links.
