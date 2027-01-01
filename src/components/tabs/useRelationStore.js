// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// useRelationStore — small helper that wires the lib's useObjectStore
// to the decidiq register/schema map for cross-schema relation tabs.
//
// Tabs mounted inside `CnObjectSidebar` need to fetch child objects
// (e.g. participants under a meeting, agenda-items under a meeting).
// CnObjectSidebar forwards `register` (parent register) but not the
// child schema slug, so each tab registers its child object type with
// the lib's useObjectStore on first use.
//
// Schema slugs are sourced from the settings store (settings.<x>Schema
// fields, populated server-side from lib/Settings/decidesk_register.json).
// Falls back to the literal slug when the settings store hasn't loaded.

// Use the decidiq-specific store instance (id 'decidiq-objects'),
// not the lib's default 'conduction-objects' store. initializeStores()
// in src/store/store.js registers all object types on this instance,
// so the relation tabs share state with the rest of the app.
import { translate as t } from '@nextcloud/l10n'
import { useObjectStore, useSettingsStore } from '../../store/store.js'

/**
 * Logical type slugs used inside the decidiq tab components.
 * Each maps to the settings key holding the OpenRegister schema slug.
 */
const TYPE_TO_SETTINGS_KEY = {
	'governance-body': 'governanceBodySchema',
	meeting: 'meetingSchema',
	participant: 'participantSchema',
	'agenda-item': 'agendaItemSchema',
	// ADR-005: motion and amendment are folded into the unified Decision
	// supertype (decisionType discriminator). The logical relation types are
	// kept so existing tab components keep working, but both now resolve to
	// the `decision` schema; callers add a `decisionType` filter to narrow.
	motion: 'decisionSchema',
	amendment: 'decisionSchema',
	'voting-round': 'votingRoundSchema',
	vote: 'voteSchema',
	decision: 'decisionSchema',
	'action-item': 'actionItemSchema',
	minutes: 'minutesSchema',
	'engagement-record': 'engagementRecordSchema',
	// C6 decision-detail-fullpicture: the route tab reads a Decision's `route`
	// relation, which resolves to DecisionStage objects (slug `decision-stage`),
	// and resolves each stage's decision-maker name from a Person or
	// GovernanceBody. These settings keys are not in SettingsService::CONFIG_KEYS,
	// so ensureRelationType falls back to the literal logical-type slug — which
	// matches the schema slug in decidesk_register.json (decision-stage / person /
	// governance-body). The mappings are kept explicit for documentation.
	'decision-stage': 'decisionStageSchema',
	person: 'personSchema',
	// model-debt-cleanup-code: GovernanceBodyMembersTab.vue + its 4 dialogs
	// read/write `membership` (Popolo Membership) instead of the deprecated
	// `participant` shim. No settings key exists, so this falls back to the
	// literal slug `membership`, matching decidesk_register.json.
	membership: 'membershipSchema',
	// publish-decisions-via-opencatalogi: the publication overview + detail
	// actions read PublicationRecord objects via the OR object API. No
	// settings key exists, so this falls back to the literal slug
	// `publication-record`, matching the schema slug in decidesk_register.json.
	'publication-record': 'publicationRecordSchema',
	// board-self-evaluation: no settings key exists for these new schemas, so
	// each falls back to its literal slug, matching decidesk_register.json.
	'board-evaluation': 'boardEvaluationSchema',
	'evaluation-template': 'evaluationTemplateSchema',
	'evaluation-response': 'evaluationResponseSchema',
}

/**
 * Ensure a logical type is registered with the shared object store.
 *
 * @param {string} type Logical type slug (key of TYPE_TO_SETTINGS_KEY).
 * @return {object} The lib's object store instance, with the type
 *                  registered (idempotent).
 */
export function ensureRelationType(type) {
	const objectStore = useObjectStore()
	const settingsStore = useSettingsStore()
	const settings = settingsStore.getSettings || {}
	const register = settings.register || 'decidiq'

	const settingsKey = TYPE_TO_SETTINGS_KEY[type]
	const schemaSlug = (settingsKey && settings[settingsKey]) || type
	const registered = objectStore.objectTypeRegistry[type]

	if (!registered) {
		objectStore.registerObjectType(type, schemaSlug, register)
	}
	return objectStore
}

// --- Membership/Person helpers (model-debt-cleanup-code) ---------------
//
// GovernanceBodyMembersTab.vue and its four dialogs (MemberAddDialog,
// MemberGroupImportDialog, MemberCsvImportDialog, MemberRoleDialog) used to
// read/write the deprecated flat `Participant` schema directly. They now
// read/write `Membership` (Popolo: relationship between a Person and a
// GovernanceBody) joined to `Person` (identity only). These helpers are
// plain functions (no Vue/DOM dependency) so they stay unit-testable —
// mirroring the PHP-side ParticipantToPersonMembershipResolver's
// email-match-else-create step (design.md Decision 1) on the client side.
// Kept in this file (not a new module) since it is already the shared home
// for the tabs' cross-schema relation plumbing.

/**
 * A Membership is active when it carries no endDate (Popolo: still
 * current) or its endDate has not passed yet: the end of the term the
 * member was entered for (bodies-term-of-office-and-step-down). Mirrors
 * the "Remove from body" semantics (endDate = departure date), matching
 * the existing member-onboarding offboarding pattern. Safe to pass to
 * Array#filter directly: it reads the clock itself.
 *
 * @param {object} membership A Membership object
 * @return {boolean} True when the membership has no endDate or it lies ahead
 * @spec openspec/specs/admin-settings/spec.md
 * @spec openspec/changes/archive/2026-11-17-bodies-term-of-office-and-step-down/specs/governance-bodies/spec.md#requirement-req-tos-005-ended-memberships-show-as-former-members-without-a-write
 */
export function isActiveMembership(membership) {
	return isActiveMembershipAt(membership, new Date())
}

/**
 * Whether a Membership is active at a given moment: no endDate, an
 * unreadable one, or one after that moment.
 *
 * @param {object} membership A Membership object
 * @param {Date|number|string} now The moment to judge at
 * @return {boolean} True when the membership has not ended at `now`
 * @spec openspec/changes/archive/2026-11-17-bodies-term-of-office-and-step-down/specs/governance-bodies/spec.md#requirement-req-tos-005-ended-memberships-show-as-former-members-without-a-write
 */
export function isActiveMembershipAt(membership, now) {
	if (!membership?.endDate) return true
	const ends = new Date(membership.endDate).getTime()
	if (Number.isNaN(ends)) return true
	return ends > new Date(now).getTime()
}

/**
 * Join one Membership to its Person into the flat display-row shape the
 * Members tab's CnDataTable and dialogs expect. Keeps the same field names
 * (`displayName`, `email`, `nextcloudUserId`) the deprecated Participant
 * shim used, so memberImport.js's duplicate-detection helpers
 * (`markGroupDuplicates`/`validateMemberRows`) keep working unchanged
 * against the new source rows.
 *
 * @param {object} membership A Membership object
 * @param {object|null} [person] The Membership's Person, or null/undefined if unresolved
 * @return {object} A denormalised display row
 * @spec openspec/specs/admin-settings/spec.md
 */
export function buildMemberRow(membership, person) {
	return {
		id: membership.id,
		person: membership.person,
		governanceBody: membership.governanceBody,
		role: membership.role || '',
		party: membership.party || '',
		votingWeight: membership.votingWeight,
		...membershipTerm(membership),
		faction: membership.faction || '',
		...personColumns(person, membership),
	}
}

/**
 * The dates a membership runs from and to, null when not set.
 *
 * @param {object} membership A Membership object
 * @return {{startDate: string|null, endDate: string|null}} The term
 */
function membershipTerm(membership) {
	return {
		startDate: membership.startDate || null,
		endDate: membership.endDate || null,
	}
}

/**
 * The Person's columns of a member row, falling back to the raw Person id
 * for the name when the Person is unresolved.
 *
 * @param {object|null} [person] The Membership's Person
 * @param {object} membership The Membership object
 * @return {{displayName: string, email: string, nextcloudUserId: string}} The columns
 */
function personColumns(person, membership) {
	return {
		displayName: person?.name || membership.person || '',
		email: person?.email || '',
		nextcloudUserId: person?.nextcloudUserId || '',
	}
}

/**
 * Filter a Membership collection to active rows and join each to its
 * Person, keyed by Person id (OpenRegister's filter API has no "is null"
 * operator, so the active/ended split happens client-side — same landmine
 * as MemberAddDialog's pre-existing negation-filter workaround).
 *
 * @param {Array<object>} memberships Membership objects
 * @param {Object<string, object>} [personsById] Person objects keyed by id
 * @return {Array<object>} Active membership rows, joined to their Person
 * @spec openspec/specs/admin-settings/spec.md
 */
export function buildMemberRows(memberships, personsById = {}) {
	return (memberships || [])
		.filter(isActiveMembership)
		.map((membership) =>
			buildMemberRow(membership, personsById[membership.person]),
		)
}

/**
 * Build a Person creation payload from raw identity fields, omitting
 * empty optional properties.
 *
 * @param {object} fields Identity fields to build the payload from
 * @param {string} fields.name Full name (Person.name, required)
 * @param {string} [fields.email] Email (Person.email)
 * @param {string} [fields.nextcloudUserId] Nextcloud UID (Person.nextcloudUserId)
 * @return {object} Person creation payload
 * @spec openspec/specs/admin-settings/spec.md
 */
export function buildPersonPayload({ name, email = '', nextcloudUserId = '' }) {
	const payload = { name: (name || '').trim() }
	if (email) {
		payload.email = email
	}
	if (nextcloudUserId) {
		payload.nextcloudUserId = nextcloudUserId
	}
	return payload
}

/**
 * Membership properties copied into a payload only when they are set, in
 * payload order.
 *
 * @type {string[]}
 */
const OPTIONAL_MEMBERSHIP_FIELDS = [
	'party',
	'startDate',
	'endDate',
	'faction',
	'onBehalfOf',
]

/**
 * Copy the optional Membership properties that are set onto a payload, in
 * payload order.
 *
 * @param {object} payload The payload being built
 * @param {object} fields The Membership fields given
 * @return {void}
 */
function copySetOptionalFields(payload, fields) {
	for (const key of OPTIONAL_MEMBERSHIP_FIELDS) {
		if (fields[key]) {
			payload[key] = fields[key]
		}
	}
}

/**
 * Build a Membership creation/update payload, omitting empty optional
 * properties.
 *
 * @param {object} fields Membership fields to build the payload from
 * @param {string} fields.personId Person UUID (Membership.person)
 * @param {string} fields.governanceBodyId GovernanceBody UUID (Membership.governanceBody)
 * @param {string} fields.role Membership.role
 * @param {string} [fields.party] Membership.party
 * @param {number} [fields.votingWeight] Membership.votingWeight
 * @param {string} [fields.id] Existing Membership id — include to update rather than create
 * @param {string} [fields.startDate] Membership.startDate (ISO)
 * @param {string} [fields.endDate] Membership.endDate (ISO), the end of the term
 * @param {string} [fields.faction] Membership.faction (faction body UUID)
 * @param {string} [fields.onBehalfOf] Membership.onBehalfOf (participating body UUID, shared bodies only)
 * @return {object} Membership creation/update payload
 * @spec openspec/specs/admin-settings/spec.md
 * @spec openspec/specs/shared-governance-bodies/spec.md#requirement-req-sgbp-001-the-secretary-keeps-the-participations-of-a-shared-body
 */
export function buildMembershipPayload(fields) {
	const payload = {
		person: fields.personId,
		governanceBody: fields.governanceBodyId,
		role: fields.role,
	}
	copySetOptionalFields(payload, fields)
	copyWeightAndId(payload, fields)
	return payload
}

/**
 * Copy the voting weight (when given, zero included) and the id of an
 * existing Membership onto a payload.
 *
 * @param {object} payload The payload being built
 * @param {object} fields The Membership fields given
 * @return {void}
 */
function copyWeightAndId(payload, fields) {
	if (fields.votingWeight !== null && fields.votingWeight !== undefined) {
		payload.votingWeight = fields.votingWeight
	}
	if (fields.id) {
		payload.id = fields.id
	}
}

/**
 * The first person whose field holds the value, or null.
 *
 * @param {object} personStore Registered object-store instance for type 'person'
 * @param {object} filter The field and value to match, for example `{ email }`
 * @return {Promise<object|null>} The person, or null when none matches
 */
async function firstPersonWhere(personStore, filter) {
	const matches = await personStore.fetchCollection('person', {
		...filter,
		_limit: 1,
	})
	return matches && matches.length > 0 ? matches[0] : null
}

/**
 * Refuse a person found by email who already holds an account other than the
 * one picked, so they are never linked silently to it
 * (one-place-for-body-members, REQ-PMB-014).
 *
 * @param {object} person The person found by email
 * @param {{email: string, account: string}} lookup The email and the account, '' for none
 * @throws {Error} When the person holds a different account than the given one
 */
function refuseOtherAccount(person, { email, account }) {
	const held = person.nextcloudUserId
	if (!account || !held || held === account) {
		return
	}
	throw new Error(
		t('decidiq', '{name} already has the account {account}.', {
			name: person.name || email,
			account: held,
		}),
	)
}

/**
 * The person found by the exact email, linked to the given account when they
 * have none yet; null when no person has that email. A person who already
 * holds a different account is refused (see refuseOtherAccount).
 *
 * @param {object} personStore Registered object-store instance for type 'person'
 * @param {{email: string, account: string}} lookup The email and the account, '' for none
 * @return {Promise<object|null>} The person, or null
 * @throws {Error} When the person holds a different account than the given one
 */
async function personByEmail(personStore, { email, account }) {
	const match = email ? await firstPersonWhere(personStore, { email }) : null
	if (!match) {
		return null
	}
	refuseOtherAccount(match, { email, account })
	return account ? linkAccount(personStore, { person: match, account }) : match
}

/**
 * Resolve an existing Person, or create a new one. With a Nextcloud account
 * the person holding that account is found first; otherwise, or when none
 * holds it, the person with the exact email. A person found by email who
 * has no account yet is linked to the given one. Mirrors the PHP crosswalk
 * resolver's email-match-else-create step (ParticipantToPersonMembershipResolver,
 * design.md Decision 1) for the client-side import/create flows —
 * deliberately conservative, never merges on a name-similarity heuristic.
 *
 * @param {object} personStore Registered object-store instance for type 'person' (fetchCollection/saveObject)
 * @param {object} fields See buildPersonPayload
 * @return {Promise<object|null>} The matched or newly created Person, or null on failure
 * @spec openspec/specs/admin-settings/spec.md
 * @spec openspec/changes/one-place-for-body-members/specs/person-and-membership/spec.md#requirement-req-pmb-014-a-body-member-is-added-in-one-place-with-their-nextcloud-account-and-role
 */
export async function resolveOrCreatePerson(personStore, fields) {
	const account = (fields.nextcloudUserId || '').trim()
	const holder = account
		? await firstPersonWhere(personStore, { nextcloudUserId: account })
		: null
	const found =
		holder
		|| (await personByEmail(personStore, {
			email: (fields.email || '').trim(),
			account,
		}))
	return found || personStore.saveObject('person', buildPersonPayload(fields))
}

/**
 * Link a person to a Nextcloud account. A person who already has an account
 * keeps it: linking never moves a person to another account.
 *
 * @param {object} personStore Registered object-store instance for type 'person'
 * @param {{person: object|null, account: string}} link The stored person and the Nextcloud user id
 * @return {Promise<object|null>} The person as stored afterwards
 * @spec openspec/changes/one-place-for-body-members/specs/person-and-membership/spec.md#requirement-req-pmb-014-a-body-member-is-added-in-one-place-with-their-nextcloud-account-and-role
 */
export async function linkAccount(personStore, { person, account }) {
	if (!person || person.nextcloudUserId || !account) {
		return person
	}
	return personStore.saveObject('person', { ...person, nextcloudUserId: account })
}

/**
 * The person other than the given one who already holds a Nextcloud account,
 * or null. Linking an account that someone else holds would give two persons
 * the same account, which the role scopes and the written-round electorate
 * cannot tell apart.
 *
 * @param {object} personStore Registered object-store instance for type 'person'
 * @param {{person: object|null, account: string}} link The person about to get the account and the Nextcloud user id
 * @return {Promise<object|null>} The other holder, or null when there is none
 * @spec openspec/changes/one-place-for-body-members/specs/person-and-membership/spec.md#requirement-req-pmb-014-a-body-member-is-added-in-one-place-with-their-nextcloud-account-and-role
 */
export async function otherAccountHolder(personStore, { person, account }) {
	const holder = account
		? await firstPersonWhere(personStore, { nextcloudUserId: account })
		: null
	return holder && String(holder.id) !== String(person?.id ?? '') ? holder : null
}
