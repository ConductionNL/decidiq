## Tasks

- [x] Register fragment: authorization on `body-governance-configuration` (create/update/delete: administrators, secretariat, the body's chair and secretary by participant row or active membership; read and list: the body's members and staff), with the schema version moved so OpenRegister re-imports it
- [x] Check that `AgendaItemSubmissions` and `WrittenRoundOpeners` still read the configuration for members (app authority, `WrittenRoundStore` with `_rbac: false`)
- [x] PHPUnit register test (`BodyConfigurationAuthorizationTest`) and the schema classified in `RegisterAuthorizationTest`
- [x] Playwright spec as a non-admin member and the chair (`tests/e2e/body-configuration-authorization.spec.ts`), written, not yet run against a live stack
- [x] Newman collection (member 403, outsider refused, chair 201 and 200): `tests/integration/decidiq-body-configuration-authorization.postman_collection.json`
- [ ] Hide "Set up configuration" from a member on the body page's Governance configuration tab (the tab arrives with PR #3774)
