<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
  - SPDX-License-Identifier: EUPL-1.2
  -->

<!--
  The links of one agenda item to places in this Nextcloud (a dashboard, a
  Deck board, a folder). Members see them as previews or plain links; an
  editor of the item adds, relabels and removes them, and every change is
  saved at once. A refused save shows the server's message and keeps the
  links the item still has.

  @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md#requirement-req-ail-004-links-show-wherever-members-follow-the-agenda
-->
<template>
	<section
		class="agenda-item-place-links"
		data-testid="agenda-item-place-links"
		:aria-label="t('decidiq', 'Links of {title}', { title: item.title || '' })">
		<CnPlaceLinks
			:modelValue="links"
			:editable="editable && !saving"
			:max="max"
			@update:modelValue="onLinks" />
		<p v-if="error" class="agenda-item-place-links__error" role="alert">
			{{ error }}
		</p>
	</section>
</template>

<script>
import { CnPlaceLinks } from '@conduction/nextcloud-vue'
import {
	agendaItemLinks,
	MAX_AGENDA_ITEM_LINKS,
	saveAgendaItemLinks,
} from '../../utils/agendaItemLinks.js'

export default {
	name: 'AgendaItemPlaceLinks',
	components: { CnPlaceLinks },
	props: {
		/** The agenda item whose links are shown. */
		item: { type: Object, required: true },
		/** Whether the viewer may change the links; the server checks it again. */
		editable: { type: Boolean, default: false },
		/** The nextcloud-vue object store that saves the item. */
		objectStore: { type: Object, default: null },
	},

	emits: ['saved'],
	data() {
		return {
			links: agendaItemLinks(this.item),
			saving: false,
			error: '',
			max: MAX_AGENDA_ITEM_LINKS,
		}
	},

	watch: {
		/**
		 * Show the links of the item the parent now passes.
		 *
		 * @param {object} next The agenda item
		 * @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md#requirement-req-ail-004-links-show-wherever-members-follow-the-agenda
		 */
		item(next) {
			this.links = agendaItemLinks(next)
		},
	},

	methods: {
		/**
		 * Save the list CnPlaceLinks emits, and put the stored list back
		 * when the server refuses it.
		 *
		 * @param {Array<object>} next The new list of links
		 * @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md#requirement-req-ail-008-whoever-may-edit-the-item-may-change-its-links
		 */
		async onLinks(next) {
			if (!this.objectStore) {
				return
			}
			this.links = next
			this.saving = true
			this.error = ''
			const result = await saveAgendaItemLinks(this.objectStore, {
				item: this.item,
				links: next,
				fallback: t('decidiq', 'The links could not be saved.'),
			})
			this.saving = false
			this.settle(result)
		},

		/**
		 * Show a refusal and restore the stored links, or pass the saved
		 * item on to the parent.
		 *
		 * @param {{item: object, error: string}} result The outcome of the save
		 * @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md#requirement-req-ail-002-only-places-in-this-nextcloud-are-accepted
		 */
		settle(result) {
			this.error = result.error
			if (result.error) {
				this.links = agendaItemLinks(this.item)
				return
			}
			this.$emit('saved', result.item)
		},
	},
}
</script>

<style scoped>
.agenda-item-place-links {
	margin-block: var(--default-grid-baseline);
}

.agenda-item-place-links__error {
	color: var(--color-error-text);
}
</style>
