<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->
<!--
 Governance body — link a member to their Nextcloud account (ADR-004 modal
 isolation). A person added earlier with only a name and email gets their
 account here, so written rounds include them and, as chair, vice-chair or
 secretary, they join the body's role scopes. The account is stored on the
 Person, so it counts for every body they sit on.
 @spec openspec/changes/one-place-for-body-members/specs/person-and-membership/spec.md#requirement-req-pmb-014-a-body-member-is-added-in-one-place-with-their-nextcloud-account-and-role
-->
<template>
	<CnDialog
		:name="t('decidiq', 'Link account')"
		size="small"
		data-testid="member-account-dialog"
		@closing="$emit('close')">
		<template #default>
			<p data-testid="member-account-member">
				{{
					t('decidiq', 'Choose the Nextcloud account of {name}.', {
						name: member.displayName || '',
					})
				}}
			</p>
			<NcSelect
				v-model="selectedAccount"
				:inputLabel="t('decidiq', 'Nextcloud account')"
				:options="accountOptions"
				label="label"
				:loading="searching"
				:filterable="false"
				data-testid="member-account-select"
				@search="onSearch" />
			<p
				v-if="error"
				class="member-account__error"
				data-testid="member-account-error">
				{{ error }}
			</p>
		</template>
		<template #actions>
			<NcButton
				variant="primary"
				:disabled="saving || !selectedAccount"
				data-testid="member-account-save"
				@click="save">
				{{ saving ? t('decidiq', 'Saving…') : t('decidiq', 'Link account') }}
			</NcButton>
			<NcButton data-testid="member-account-cancel" @click="$emit('close')">
				{{ t('decidiq', 'Cancel') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { NcButton, NcSelect } from '@nextcloud/vue'
import {
	ensureRelationType,
	linkAccount,
	otherAccountHolder,
} from '../components/tabs/useRelationStore.js'
import { searchDelegateUsers } from '../components/userSettings/userPreferences.js'

export default {
	name: 'MemberAccountDialog',

	components: {
		CnDialog,
		NcButton,
		NcSelect,
	},

	props: {
		/** The member row: its `person` id and `displayName`. */
		member: { type: Object, required: true },
	},

	emits: ['close', 'saved'],

	data() {
		return {
			selectedAccount: null,
			accountOptions: [],
			searching: false,
			searchTimer: null,
			saving: false,
			error: '',
		}
	},

	beforeUnmount() {
		clearTimeout(this.searchTimer)
	},

	methods: {
		/**
		 * Debounced search for Nextcloud accounts as the clerk types.
		 *
		 * @param {string} search The typed search term.
		 * @spec openspec/changes/one-place-for-body-members/specs/person-and-membership/spec.md#requirement-req-pmb-014-a-body-member-is-added-in-one-place-with-their-nextcloud-account-and-role
		 */
		onSearch(search) {
			clearTimeout(this.searchTimer)
			if (!search || search.length < 2) {
				return
			}
			this.searchTimer = setTimeout(async () => {
				this.searching = true
				try {
					this.accountOptions = await searchDelegateUsers(search)
				} finally {
					this.searching = false
				}
			}, 300)
		},

		/**
		 * Store the account on the member's person.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/one-place-for-body-members/specs/person-and-membership/spec.md#requirement-req-pmb-014-a-body-member-is-added-in-one-place-with-their-nextcloud-account-and-role
		 */
		async save() {
			this.saving = true
			this.error = ''
			try {
				await this.linkSelectedAccount()
				this.$emit('saved')
				this.$emit('close')
			} catch (e) {
				this.error =
					e?.message
					|| this.t('decidiq', 'The account could not be linked.')
			} finally {
				this.saving = false
			}
		},

		/**
		 * Link the chosen account to the member's person, refusing an account
		 * another person holds.
		 *
		 * @return {Promise<void>}
		 * @throws {Error} When another person holds the account or the link was not stored.
		 * @spec openspec/changes/one-place-for-body-members/specs/person-and-membership/spec.md#requirement-req-pmb-014-a-body-member-is-added-in-one-place-with-their-nextcloud-account-and-role
		 */
		async linkSelectedAccount() {
			const personStore = ensureRelationType('person')
			const person = await personStore.fetchObject(
				'person',
				String(this.member.person),
			)
			const link = { person, account: this.selectedAccount?.id || '' }
			await this.refuseOtherHolder(personStore, link)
			const stored = await linkAccount(personStore, link)
			if (!stored?.nextcloudUserId) {
				throw new Error(
					this.t('decidiq', 'The account could not be linked.'),
				)
			}
		},

		/**
		 * Refuse an account that another person already holds.
		 *
		 * @param {object} personStore The registered person store
		 * @param {{person: object|null, account: string}} link The person and the account to link
		 * @return {Promise<void>}
		 * @throws {Error} Naming the person who holds the account.
		 * @spec openspec/changes/one-place-for-body-members/specs/person-and-membership/spec.md#requirement-req-pmb-014-a-body-member-is-added-in-one-place-with-their-nextcloud-account-and-role
		 */
		async refuseOtherHolder(personStore, link) {
			const holder = await otherAccountHolder(personStore, link)
			if (holder) {
				throw new Error(
					this.t('decidiq', 'This account already belongs to {name}.', {
						name: holder.name || link.account,
					}),
				)
			}
		},
	},
}
</script>

<style scoped>
.member-account__error {
	color: var(--color-error);
	margin: 8px 0 0;
}
</style>
