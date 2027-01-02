<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
 The opener's block of personal answer links on a written decision (REQ-WRS-008).

 Lists every member's Nextcloud link and portal link with a copy button and
 the member's answer so far. The server only gives the list to the member
 who opened the round and to the chair, vice-chair or secretary of the body;
 for anyone else it shows nothing.
-->
<template>
	<section
		v-if="list"
		class="decidiq-written-links"
		data-testid="written-round-links">
		<h4 class="decidiq-written-links__title">
			{{ t('decidiq', 'Answer links') }}
		</h4>
		<p class="decidiq-written-links__hint">
			<template v-if="list.open">
				{{
					t(
						'decidiq',
						'Each member was sent their own links by notification and mail.',
					)
				}}
			</template>
			<template v-else>
				{{
					t(
						'decidiq',
						'The round is closed: the links show the result and take no answer.',
					)
				}}
			</template>
		</p>
		<p v-if="copyError" class="decidiq-written-links__error" role="alert">
			{{ copyError }}
		</p>
		<CnDataTable
			:columns="columns"
			:rows="rows"
			rowKey="membership"
			:emptyText="t('decidiq', 'Nobody was asked to answer.')">
			<template #column-answer="{ value }">
				{{ value ? answerLabel(value) : t('decidiq', 'No answer') }}
			</template>
			<template #column-inAppLink="{ row, value }">
				<span class="decidiq-written-links__link">
					<a :href="value">{{ value }}</a>
					<NcButton
						variant="tertiary"
						:aria-label="
							t('decidiq', 'Copy the Nextcloud link of {name}', {
								name: row.name,
							})
						"
						:data-testid="'written-link-copy-inapp-' + row.userId"
						@click="copy(value, row.membership + ':inApp')">
						{{
							copied === row.membership + ':inApp'
								? t('decidiq', 'Link copied')
								: t('decidiq', 'Copy')
						}}
					</NcButton>
				</span>
			</template>
			<template #column-portalLink="{ row, value }">
				<span class="decidiq-written-links__link">
					<a :href="value">{{ value }}</a>
					<NcButton
						variant="tertiary"
						:aria-label="
							t('decidiq', 'Copy the portal link of {name}', {
								name: row.name,
							})
						"
						:data-testid="'written-link-copy-portal-' + row.userId"
						@click="copy(value, row.membership + ':portal')">
						{{
							copied === row.membership + ':portal'
								? t('decidiq', 'Link copied')
								: t('decidiq', 'Copy')
						}}
					</NcButton>
				</span>
			</template>
		</CnDataTable>
	</section>
</template>

<script>
import { CnDataTable } from '@conduction/nextcloud-vue'
import { NcButton } from '@nextcloud/vue'
import { fetchAnswerLinks } from '../../utils/writtenRound.js'

export default {
	name: 'WrittenRoundLinksBlock',
	components: { CnDataTable, NcButton },

	props: {
		/** The written round whose links are listed. */
		roundId: { type: String, required: true },
		/** Member names by Nextcloud user id, as the decision page already read them. */
		names: { type: Object, default: () => ({}) },
		/** Turns an answer id into its label. */
		answerLabel: { type: Function, default: (value) => value },
	},

	data() {
		return { list: null, copied: '', copyError: '' }
	},

	computed: {
		/** @spec openspec/changes/written-round-answer-links/specs/written-resolution/spec.md#requirement-req-wrs-008-each-member-gets-a-personal-answer-link-in-nextcloud-and-on-the-portal */
		columns() {
			return [
				{ key: 'name', label: this.t('decidiq', 'Member') },
				{ key: 'answer', label: this.t('decidiq', 'Answer') },
				{ key: 'inAppLink', label: this.t('decidiq', 'Nextcloud link') },
				{ key: 'portalLink', label: this.t('decidiq', 'Portal link') },
			]
		},

		/** @spec openspec/changes/written-round-answer-links/specs/written-resolution/spec.md#requirement-req-wrs-008-each-member-gets-a-personal-answer-link-in-nextcloud-and-on-the-portal */
		rows() {
			return (this.list?.links || []).map((link) => ({
				...link,
				name: this.names[link.userId] || link.userId,
			}))
		},
	},

	watch: {
		roundId: { immediate: true, handler: 'load' },
	},

	methods: {
		/**
		 * Read the list; a refusal leaves the block hidden.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/written-round-answer-links/specs/written-resolution/spec.md#requirement-req-wrs-008-each-member-gets-a-personal-answer-link-in-nextcloud-and-on-the-portal
		 */
		async load() {
			try {
				this.list = await fetchAnswerLinks(this.roundId)
			} catch {
				this.list = null
			}
		},

		/**
		 * Copy one link to the clipboard.
		 *
		 * @param {string} link The link.
		 * @param {string} key Which link, to show it as copied.
		 * @return {Promise<void>}
		 * @spec openspec/changes/written-round-answer-links/specs/written-resolution/spec.md#requirement-req-wrs-008-each-member-gets-a-personal-answer-link-in-nextcloud-and-on-the-portal
		 */
		async copy(link, key) {
			this.copyError = ''
			try {
				await navigator.clipboard.writeText(link)
				this.copied = key
			} catch {
				this.copyError = this.t(
					'decidiq',
					'The link could not be copied. Select it and copy it yourself.',
				)
			}
		},
	},
}
</script>

<style scoped>
.decidiq-written-links {
	margin-top: calc(var(--default-grid-baseline) * 4);
}

.decidiq-written-links__title {
	margin: 0;
	font-weight: bold;
}

.decidiq-written-links__hint {
	color: var(--color-text-maxcontrast);
}

.decidiq-written-links__error {
	color: var(--color-error-text);
}

.decidiq-written-links__link {
	display: inline-flex;
	align-items: center;
	gap: calc(var(--default-grid-baseline) * 2);
	word-break: break-all;
}
</style>
