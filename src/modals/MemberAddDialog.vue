<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
 Governance body — add-member dialog (ADR-004 modal isolation).

 model-debt-cleanup-code: this used to pick an already-existing, unlinked
 Participant from a list. Participant no longer models body membership —
 a Person can hold multiple Memberships across bodies, so there is no
 equivalent "unassigned participant" pool. This dialog now creates a
 Membership linking a Person (matched by email, or created) to the body,
 mirroring the crosswalk resolver's own match-or-create step
 (design.md Decision 1).

 The Nextcloud account picker links the person to their account, so the
 member is in the written-round electorate and, as chair, vice-chair or
 secretary, in the body's role scopes (one-place-for-body-members).
 A shared body also asks on behalf of which participating organisation
 the member sits (bodies-shared-body-participations, bod-13).

 The form asks the member's term: "Termijn begint", defaulting to the start
 of the body's current term, and "Termijn eindigt", both stored on the
 Membership (bodies-term-of-office-and-step-down, bod-07).

 @spec openspec/specs/admin-settings/spec.md
 @spec openspec/specs/shared-governance-bodies/spec.md#requirement-req-sgbp-001-the-secretary-keeps-the-participations-of-a-shared-body
 @spec openspec/changes/archive/2026-11-17-bodies-term-of-office-and-step-down/specs/governance-bodies/spec.md#requirement-req-tos-001-a-members-term-is-entered-when-the-member-is-added
 @spec openspec/changes/one-place-for-body-members/specs/person-and-membership/spec.md#requirement-req-pmb-014-a-body-member-is-added-in-one-place-with-their-nextcloud-account-and-role
-->
<template>
	<CnDialog
		:name="t('decidiq', 'Add member')"
		size="normal"
		data-testid="member-add-dialog"
		@closing="$emit('close')">
		<template #default>
			<div class="member-add__form">
				<NcSelect
					v-model="selectedAccount"
					:inputLabel="t('decidiq', 'Nextcloud account')"
					:options="accountOptions"
					label="label"
					:loading="searchingAccounts"
					:filterable="false"
					data-testid="member-add-account"
					@search="onAccountSearch" />
				<p class="member-add__hint">
					{{
						t(
							'decidiq',
							"Pick the person's account so they can chair, sign and answer written rounds.",
						)
					}}
				</p>
				<NcTextField
					v-model="name"
					data-testid="member-add-name"
					:label="t('decidiq', 'Name')"
					:placeholder="t('decidiq', 'e.g. Roos de Vries')" />
				<NcTextField
					v-model="email"
					type="email"
					data-testid="member-add-email"
					:label="t('decidiq', 'Email')"
					:placeholder="t('decidiq', 'name@example.org')" />
				<p class="member-add__hint">
					{{
						t(
							'decidiq',
							'An existing person with this email will be reused; otherwise a new one is created.',
						)
					}}
				</p>
				<NcSelect
					v-model="selectedRole"
					:inputLabel="t('decidiq', 'Role')"
					:options="roleOptions"
					label="label"
					:clearable="false"
					data-testid="member-add-role" />
				<NcDateTimePickerNative
					id="member-add-start"
					v-model="startDate"
					type="date"
					data-testid="member-add-start"
					:label="t('decidiq', 'Term start date')" />
				<NcDateTimePickerNative
					id="member-add-end"
					v-model="endDate"
					type="date"
					data-testid="member-add-end"
					:label="t('decidiq', 'Term end date')" />
				<NcSelect
					v-if="factionOptions.length"
					v-model="selectedFaction"
					:inputLabel="t('decidiq', 'Faction')"
					:options="factionOptions"
					label="label"
					data-testid="member-add-faction" />
				<NcSelect
					v-if="onBehalfOfOptions.length"
					v-model="selectedOnBehalfOf"
					:inputLabel="t('decidiq', 'On behalf of')"
					:options="onBehalfOfOptions"
					label="label"
					data-testid="member-add-on-behalf-of" />
				<NcTextField
					v-model="party"
					data-testid="member-add-party"
					:label="t('decidiq', 'Party')"
					:placeholder="t('decidiq', 'e.g. GroenLinks')" />
				<p
					v-if="error"
					class="member-add__error"
					data-testid="member-add-error">
					{{ error }}
				</p>
			</div>
		</template>
		<template #actions>
			<NcButton
				variant="primary"
				:disabled="linking || !name.trim()"
				data-testid="member-add-submit"
				@click="link">
				{{ linking ? t('decidiq', 'Adding…') : t('decidiq', 'Add member') }}
			</NcButton>
			<NcButton data-testid="member-add-cancel" @click="$emit('close')">
				{{ t('decidiq', 'Cancel') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import {
	NcButton,
	NcDateTimePickerNative,
	NcSelect,
	NcTextField,
} from '@nextcloud/vue'
import {
	buildMembershipPayload,
	ensureRelationType,
	resolveOrCreatePerson,
} from '../components/tabs/useRelationStore.js'
import { searchDelegateUsers } from '../components/userSettings/userPreferences.js'
import { factionsOf, startOfDay } from '../utils/bodyMembership.js'
import {
	isSharedBody,
	onBehalfOfOptions,
	PARTICIPATION_SCHEMA,
	participationQuery,
} from '../utils/bodyParticipations.js'
import { DEFAULT_ROLE, MEMBER_ROLES } from '../utils/memberImport.js'
import { saveOrThrow } from '../utils/saveOrThrow.js'
import { defaultTermStart, membershipTerm } from '../utils/stepDownSchedule.js'

/**
 * The identity the member is entered with, and their role and faction.
 *
 * @return {object} The initial data fields
 */
function personFields() {
	return {
		name: '',
		email: '',
		party: '',
		selectedRole: null,
		factionOptions: [],
		selectedFaction: null,
		onBehalfOfOptions: [],
		selectedOnBehalfOf: null,
	}
}

/**
 * The member's Nextcloud account ({ id, label }) and its search state.
 *
 * @return {object} The initial data fields
 */
function accountFields() {
	return {
		selectedAccount: null,
		accountOptions: [],
		searchingAccounts: false,
		accountSearchTimer: null,
	}
}

/**
 * The term: it starts at the body's current term start (set once the body
 * loads), today until then or when the body has none, and ends empty unless
 * the clerk enters the end of the term.
 *
 * @return {object} The initial data fields
 */
function termFields() {
	return { startDate: new Date(), endDate: null }
}

export default {
	name: 'MemberAddDialog',
	components: {
		NcButton,
		NcDateTimePickerNative,
		CnDialog,
		NcSelect,
		NcTextField,
	},

	props: {
		/** OR object id of the governance body the new member is linked to. */
		bodyId: { type: [String, Number], required: true },
	},

	emits: ['close', 'linked'],
	data() {
		return {
			...personFields(),
			...accountFields(),
			...termFields(),
			linking: false,
			error: '',
		}
	},

	computed: {
		/** @spec openspec/specs/admin-settings/spec.md */
		roleOptions() {
			const labels = {
				chair: this.t('decidiq', 'Chair'),
				'vice-chair': this.t('decidiq', 'Vice-chair'),
				secretary: this.t('decidiq', 'Secretary'),
				treasurer: this.t('decidiq', 'Treasurer'),
				member: this.t('decidiq', 'Member'),
				observer: this.t('decidiq', 'Observer'),
				guest: this.t('decidiq', 'Guest'),
			}
			return MEMBER_ROLES.map((role) => ({
				id: role,
				label: labels[role] || role,
			}))
		},
	},

	watch: {
		/** @spec openspec/changes/one-place-for-body-members/specs/person-and-membership/spec.md#requirement-req-pmb-014-a-body-member-is-added-in-one-place-with-their-nextcloud-account-and-role */
		selectedAccount(account) {
			this.onAccountChosen(account)
		},
	},

	/** @spec openspec/specs/governance-bodies/spec.md#requirement-req-bmt-003-members-belong-to-a-faction-with-its-own-workspace */
	async created() {
		this.selectedRole =
			this.roleOptions.find((o) => o.id === DEFAULT_ROLE) || null
		try {
			const bodies = await ensureRelationType(
				'governance-body',
			).fetchCollection('governance-body', {
				parentBody: this.bodyId,
				bodyType: 'faction',
				_limit: 100,
			})
			this.factionOptions = factionsOf(bodies, this.bodyId)
		} catch {
			this.factionOptions = []
		}
		const body = await this.loadBody()
		this.startDate = defaultTermStart(body)
		await this.loadOnBehalfOf(body)
	},

	beforeUnmount() {
		clearTimeout(this.accountSearchTimer)
	},

	methods: {
		/**
		 * Debounced search for Nextcloud accounts as the clerk types.
		 *
		 * @param {string} search The typed search term.
		 * @spec openspec/changes/one-place-for-body-members/specs/person-and-membership/spec.md#requirement-req-pmb-014-a-body-member-is-added-in-one-place-with-their-nextcloud-account-and-role
		 */
		onAccountSearch(search) {
			clearTimeout(this.accountSearchTimer)
			if (!search || search.length < 2) {
				return
			}
			this.accountSearchTimer = setTimeout(async () => {
				this.searchingAccounts = true
				try {
					this.accountOptions = await searchDelegateUsers(search)
				} finally {
					this.searchingAccounts = false
				}
			}, 300)
		},

		/**
		 * A chosen account fills the name when it is still empty.
		 *
		 * @param {{id: string, label: string}|null} account The chosen account.
		 * @spec openspec/changes/one-place-for-body-members/specs/person-and-membership/spec.md#requirement-req-pmb-014-a-body-member-is-added-in-one-place-with-their-nextcloud-account-and-role
		 */
		onAccountChosen(account) {
			if (account && !this.name.trim()) {
				this.name = account.label || account.id
			}
		},

		/**
		 * The body the member is added to; null when it cannot be read.
		 *
		 * @return {Promise<object|null>}
		 * @spec openspec/changes/archive/2026-11-17-bodies-term-of-office-and-step-down/specs/governance-bodies/spec.md#requirement-req-tos-001-a-members-term-is-entered-when-the-member-is-added
		 */
		async loadBody() {
			try {
				return await ensureRelationType('governance-body').fetchObject(
					'governance-body',
					String(this.bodyId),
				)
			} catch {
				return null
			}
		},

		/**
		 * On a shared body, load the participating organisations the new
		 * member can sit on behalf of. Other bodies get no options, so the
		 * field stays hidden.
		 *
		 * @param {object|null} body The body the member is added to.
		 * @return {Promise<void>}
		 * @spec openspec/specs/shared-governance-bodies/spec.md#requirement-req-sgbp-001-the-secretary-keeps-the-participations-of-a-shared-body
		 */
		async loadOnBehalfOf(body) {
			try {
				const bodyStore = ensureRelationType('governance-body')
				if (!isSharedBody(body)) {
					this.onBehalfOfOptions = []
					return
				}
				const participations = await ensureRelationType(
					PARTICIPATION_SCHEMA,
				).fetchCollection(
					PARTICIPATION_SCHEMA,
					participationQuery(this.bodyId),
				)
				const ids = [
					...new Set((participations || []).map((p) => p.component)),
				].filter(Boolean)
				const bodies = await Promise.all(
					ids.map((id) =>
						bodyStore
							.fetchObject('governance-body', id)
							.catch(() => null),
					),
				)
				const bodiesById = Object.fromEntries(
					bodies.filter(Boolean).map((b) => [b.id, b]),
				)
				this.onBehalfOfOptions = onBehalfOfOptions(
					participations || [],
					bodiesById,
				)
			} catch {
				this.onBehalfOfOptions = []
			}
		},

		/**
		 * Resolve (match by email, else create) a Person for the entered
		 * identity fields, then create a Membership linking it to this body
		 * (design.md Decision 1's match-or-create step, client-side).
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/admin-settings/spec.md
		 * @spec openspec/specs/governance-bodies/spec.md#requirement-req-bmt-001-a-membership-records-from-when-to-when
		 * @spec openspec/changes/archive/2026-11-17-bodies-term-of-office-and-step-down/specs/governance-bodies/spec.md#requirement-req-tos-001-a-members-term-is-entered-when-the-member-is-added
		 */
		async link() {
			const term = this.name.trim() ? this.enteredTerm() : null
			if (!term) {
				return
			}
			this.linking = true
			this.error = await this.addMembership(term)
			this.linking = false
			if (!this.error) {
				this.$emit('linked')
				this.$emit('close')
			}
		},

		/**
		 * The term the clerk entered, or null (with the error set) when it
		 * ends before it begins.
		 *
		 * @return {object|null} The term from membershipTerm(), or null
		 * @spec openspec/specs/admin-settings/spec.md
		 */
		enteredTerm() {
			const term = membershipTerm(
				startOfDay(this.startDate),
				startOfDay(this.endDate),
			)
			if (!term.valid) {
				this.error = this.t(
					'decidiq',
					'The term cannot end before it begins.',
				)
				return null
			}
			return term
		},

		/**
		 * Create the Membership of the resolved Person for the entered term.
		 *
		 * @param {object} term The valid term from membershipTerm()
		 * @return {Promise<string>} The error message, or '' when it was added
		 * @spec openspec/specs/admin-settings/spec.md
		 */
		async addMembership(term) {
			try {
				const personId = await this.resolvePersonId()
				await saveOrThrow(
					ensureRelationType('membership'),
					'membership',
					this.membershipPayload(personId, term),
				)
				return ''
			} catch (e) {
				return e?.message || this.t('decidiq', 'Failed to add member.')
			}
		},

		/**
		 * The identity entered in the dialog: name, email and the chosen account.
		 *
		 * @return {object} The identity to match or create a Person from
		 * @spec openspec/specs/admin-settings/spec.md
		 */
		enteredIdentity() {
			return {
				name: this.name.trim(),
				email: this.email.trim(),
				nextcloudUserId: this.selectedAccount?.id || '',
			}
		},

		/**
		 * The id of the Person matched or created for the entered identity.
		 *
		 * @return {Promise<string>} The Person id
		 * @throws {Error} When no person could be created or matched.
		 * @spec openspec/specs/admin-settings/spec.md
		 */
		async resolvePersonId() {
			const person = await resolveOrCreatePerson(
				ensureRelationType('person'),
				this.enteredIdentity(),
			)
			if (!person?.id) {
				throw new Error(
					this.t('decidiq', 'Could not create or match a person.'),
				)
			}
			return person.id
		},

		/**
		 * The Membership payload of the entered fields.
		 *
		 * @param {string} personId The Person id
		 * @param {object} term The valid term from membershipTerm()
		 * @return {object} The payload for buildMembershipPayload()
		 * @spec openspec/specs/admin-settings/spec.md
		 */
		membershipPayload(personId, term) {
			return buildMembershipPayload({
				personId,
				governanceBodyId: this.bodyId,
				role: this.selectedRole?.id || DEFAULT_ROLE,
				party: this.party.trim(),
				startDate: term.startDate,
				endDate: term.endDate,
				faction: this.selectedFaction?.id || '',
				onBehalfOf: this.selectedOnBehalfOf?.id || '',
			})
		},
	},
}
</script>

<style scoped>
.member-add__form {
	display: flex;
	flex-direction: column;
	gap: 12px;
}

.member-add__hint {
	color: var(--color-text-maxcontrast);
	margin: -4px 0 0;
	font-size: 0.85em;
}

.member-add__error {
	color: var(--color-error);
	margin: 8px 0 0;
}
</style>
