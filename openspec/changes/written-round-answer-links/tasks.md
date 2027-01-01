# Tasks

- [ ] 1. Amend board DcWrittenDecision (links block, copy buttons) and draw the portal answer board (design sub-agent).
- [ ] 2. Token service: derive, verify (constant time), expire at the deadline or close; the per-member link list on the round with hashed tokens.
- [ ] 3. Notification and mail per member, each carrying that member's two links (mail through Nextcloud's mailer).
- [ ] 4. Portal contribution: an `answerWrittenRound` action (PortalActions / PortalContributionProvider) that resolves the token, checks the signed-in portal identity maps to the member's Nextcloud account, and calls `WrittenRoundAnswerer`; audit "answered through the portal".
- [ ] 5. WrittenResolutionTab: links block for the opener; the in-app link opens the answer panel.
- [ ] 6. PHPUnit for token derive, verify and expiry and the identity check, Newman for the portal action, Playwright for the in-app link.
