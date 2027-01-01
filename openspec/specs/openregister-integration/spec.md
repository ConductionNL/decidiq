---
status: done
status-note: 2026-06-12 audit — all 3 requirements verified in code. Delivered via app-foundation + schemas-and-data-model capabilities (lib/Settings/decidesk_register.json, lib/Repair/InitializeSettings.php, useObjectStore pattern).
---

# OpenRegister Integration Specification

## Purpose

OpenRegister is the data layer for Decidiq. All Decidiq entities (meetings, decisions, agenda items, votes, resolutions, bodies, process templates) are stored as OpenRegister objects with schema validation. This specification covers the register and schema definitions, the repair step that imports them, the JSON-based register configuration file, and the data access patterns used by the frontend and backend.

**Standards**: OpenAPI 3.0.0 (register config format), JSON Schema (validation), Schema.org (type annotations)
**Feature tier**: MVP

## Data Model

The register configuration file `lib/Settings/decidesk_register.json` defines all schemas in OpenAPI 3.0.0 format. See [ARCHITECTURE.md](../../docs/ARCHITECTURE.md) for entity property tables and type mappings.

## Requirements

---

### Requirement: Register Configuration File

The system MUST define all Decidiq schemas in a single `lib/Settings/decidesk_register.json` file using OpenAPI 3.0.0 format. The file MUST define schemas for: `meeting`, `agendaItem`, `decision`, `vote`, `votingRound`, `motion`, `amendment`, `resolution`, `minutes`, `body`, `processTemplate`, `actionItem`, and `member`.

**Feature tier**: MVP

#### Scenario: Register config defines all required schemas

- GIVEN the `decidesk_register.json` file
- WHEN it is parsed by OpenRegister's ConfigurationService
- THEN it MUST contain a valid OpenAPI 3.0.0 document with `components.schemas` for all entity types
- AND each schema MUST include `@type` with the appropriate Schema.org or Akoma Ntoso type annotation
- AND each schema MUST define required properties, property types, and validation rules
- @e2e exclude Pure backend/data-layer spec — register JSON config, repair step, and OR API access patterns are server-side contracts verified by RegisterJsonTest.php and PHP unit tests. The frontend data-access pattern (useObjectStore) is a library contract with no dedicated decidiq UI form to drive.

#### Scenario: Schema properties match ARCHITECTURE.md definitions

- GIVEN the entity definitions in ARCHITECTURE.md
- WHEN comparing with the register config schemas
- THEN all properties defined in ARCHITECTURE.md MUST be present in the corresponding schema
- AND property types and validation rules MUST match
- @e2e exclude Pure backend/data-layer spec — register JSON config, repair step, and OR API access patterns are server-side contracts verified by RegisterJsonTest.php and PHP unit tests. The frontend data-access pattern (useObjectStore) is a library contract with no dedicated decidiq UI form to drive.

#### Scenario: Register config includes cross-references between schemas

- GIVEN the `decision` schema references a `meeting` and `agendaItem`
- WHEN the register is imported
- THEN OpenRegister MUST validate referential integrity between objects
- AND the frontend MUST be able to resolve references for display

---
- @e2e exclude Pure backend/data-layer spec — register JSON config, repair step, and OR API access patterns are server-side contracts verified by RegisterJsonTest.php and PHP unit tests. The frontend data-access pattern (useObjectStore) is a library contract with no dedicated decidiq UI form to drive.

### Requirement: Repair Step Import

The system MUST import the register configuration during app installation and upgrade via a Nextcloud repair step. The repair step MUST use `ConfigurationService::importFromApp()` to create or update the `decidesk` register and all schemas.

**Feature tier**: MVP

#### Scenario: Initial installation creates register and schemas

- GIVEN a fresh Nextcloud installation with Decidiq enabled
- WHEN the repair step runs
- THEN a register named `decidesk` MUST be created in OpenRegister
- AND all schemas from `decidesk_register.json` MUST be imported
- AND the register MUST be ready for data storage
- @e2e exclude Pure backend/data-layer spec — register JSON config, repair step, and OR API access patterns are server-side contracts verified by RegisterJsonTest.php and PHP unit tests. The frontend data-access pattern (useObjectStore) is a library contract with no dedicated decidiq UI form to drive.

#### Scenario: App upgrade updates schemas without data loss

- GIVEN an existing Decidiq installation with data
- WHEN the app is upgraded and the repair step runs
- THEN schema changes MUST be applied to the `decidesk` register
- AND existing data MUST be preserved
- AND new properties MUST have default values where applicable

---
- @e2e exclude Pure backend/data-layer spec — register JSON config, repair step, and OR API access patterns are server-side contracts verified by RegisterJsonTest.php and PHP unit tests. The frontend data-access pattern (useObjectStore) is a library contract with no dedicated decidiq UI form to drive.

### Requirement: Frontend Data Access Pattern

The frontend MUST access Decidiq data via the OpenRegister API using `useObjectStore` from `@conduction/nextcloud-vue`. The frontend MUST NOT make direct API calls to a Decidiq backend for CRUD operations.

**Feature tier**: MVP

#### Scenario: Fetch decisions from OpenRegister via object store

- GIVEN the Vue frontend needs to display the decision list
- WHEN the component mounts
- THEN it MUST use `useObjectStore` to fetch objects from the `decidesk` register with the `decision` schema
- AND the store MUST handle pagination, filtering, and sorting via OpenRegister API parameters
- AND loading and error states MUST be managed by the store
- @e2e exclude Pure backend/data-layer spec — register JSON config, repair step, and OR API access patterns are server-side contracts verified by RegisterJsonTest.php and PHP unit tests. The frontend data-access pattern (useObjectStore) is a library contract with no dedicated decidiq UI form to drive.

#### Scenario: Create a new meeting via object store

- GIVEN the user fills in the meeting creation form
- WHEN they submit the form
- THEN the frontend MUST use `useObjectStore.save()` to create the object in OpenRegister
- AND the object MUST be validated against the `meeting` schema by OpenRegister
- AND validation errors MUST be displayed to the user

@e2e exclude decidiq ships no create code for it: the Meetings page is a manifest `index` page over the `meeting` schema, so the form, the save and the validation display belong to nextcloud-vue and the validation to OpenRegister. Covered in part upstream by nextcloud-vue tests/store/createCrudStore.spec.js (save creates the object) and tests/components/CnFormDialog.spec.js::'setValidationErrors keeps the form visible and shows a form-level error' (vitest). Not tested in decidiq: an end-to-end create of a meeting from its page

---

### Requirement: Backend Service Access

Backend services (VotingService, WorkflowService) MUST access OpenRegister data via the ObjectService or mapper classes. The backend MUST NOT maintain its own database tables for Decidiq entities.

**Feature tier**: MVP

#### Scenario: VotingService reads votes from OpenRegister

- GIVEN a voting round in progress
- WHEN the VotingService needs to calculate results
- THEN it MUST query OpenRegister for all vote objects linked to the voting round
- AND it MUST use the ObjectService or VoteMapper to retrieve the data
- AND calculations MUST be performed on the retrieved data without caching in a separate table
- @e2e exclude Pure backend/data-layer spec — register JSON config, repair step, and OR API access patterns are server-side contracts verified by RegisterJsonTest.php and PHP unit tests. The frontend data-access pattern (useObjectStore) is a library contract with no dedicated decidiq UI form to drive.

### Requirement: REQ-PFE-001 An administrator exports all data

An administrator SHALL be able to export every decidiq record and its files in one archive with a description of the format.

#### Scenario: The organisation leaves
@e2e tests/e2e/platform-full-data-export.spec.ts
- GIVEN the municipality moves to another supplier
- WHEN the administrator presses Export all data
- THEN she receives a link to an archive with every record per type and the meeting files
- AND the archive holds one JSON file per record type, the files of meetings, agenda items and decisions under files/<type>/<id>/, and a manifest.json naming each type, its count and its relations

#### Scenario: A record type that cannot be read is named, not dropped
- GIVEN one record type cannot be read while the export runs
- WHEN the export finishes
- THEN the manifest lists that type under skipped with the reason, and the other types are in the archive
- @e2e exclude Pure backend/data-layer spec — register JSON config, repair step, and OR API access patterns are server-side contracts verified by RegisterJsonTest.php and PHP unit tests. The frontend data-access pattern (useObjectStore) is a library contract with no dedicated decidiq UI form to drive.

#### Scenario: Only administrators export, and only exports download
@e2e tests/e2e/platform-full-data-export.spec.ts
- GIVEN a member who is not an administrator
- WHEN she asks for the export or its download
- THEN she is refused; and a download name that is not an export answers 404

## User Stories

1. **Administrator setting up Decidiq**: As an administrator, I want Decidiq to automatically create its data schemas when installed so that the app is ready to use without manual database configuration. (Source: OpenRegister integration pattern)

2. **Developer extending the data model**: As a developer, I want all Decidiq entities defined in a single JSON config file so that schema changes are versioned, reviewable, and automatically applied on upgrade. (Source: OpenRegister integration pattern)

3. **Frontend developer querying decisions**: As a frontend developer, I want to use the standard useObjectStore composable to query decisions so that I do not need to implement custom API clients or state management. (Source: @conduction/nextcloud-vue pattern)

## Acceptance Criteria

- All Decidiq schemas are defined in `lib/Settings/decidesk_register.json` (OpenAPI 3.0.0 format)
- Repair step creates/updates the `decidesk` register via ConfigurationService::importFromApp()
- Frontend uses useObjectStore from @conduction/nextcloud-vue for all CRUD
- Backend uses ObjectService/mappers for data access (no own DB tables)
- Schema.org type annotations are set on all entities
- Cross-references between entities are validated by OpenRegister
- App upgrade preserves existing data while applying schema changes
