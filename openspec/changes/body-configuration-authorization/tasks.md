## Tasks

- [x] Register fragment: authorization on `body-governance-configuration` (create/update/delete: administrators, secretariat, the body's chair and secretary; read: the body's members and staff)
- [x] Check that `AgendaItemSubmissions` and `WrittenRoundOpeners` still read the configuration for members (app authority, `WrittenRoundStore` with `_rbac: false`)
- [x] PHPUnit register test (`BodyConfigurationAuthorizationTest`)
- [x] Playwright spec as a non-admin member and the chair (`tests/e2e/body-configuration-authorization.spec.ts`), written, not yet run against a live stack
- [ ] Newman request (member 403, chair 200)
- [ ] Hide "Set up configuration" from a member on the body page's Governance configuration tab
