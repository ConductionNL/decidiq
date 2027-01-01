<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
 Detail widget: the links of the items of an agenda template, the standing
 agenda of a series (agenda-item-links REQ-AIL-007). Each item of the template
 shows its links with CnPlaceLinks; a change saves the template, and the
 meetings generated from it start with the same links. The server refuses a
 link to another site, and the refusal is shown here with the links left as
 they were.

 @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md
-->
<template>
	<div class="decidiq-tab decidiq-tab--template-links" data-testid="agenda-template-links-tab">
		<NcLoadingIcon v-if="loading" :size="32" />
		<CnNoteCard
			v-else-if="error && !template"
			type="error"
			data-testid="agenda-template-links-load-error">
			{{ error }}
		</CnNoteCard>

		<template v-else-if="template">
			<CnNoteCard
				v-if="error"
				type="error"
				data-testid="agenda-template-links-error">
				{{ error }}
			</CnNoteCard>
			<p v-if="!templateItems().length" class="decidiq-tab__empty">
				{{ t('decidiq', 'This template has no agenda items yet.') }}
			</p>
			<section
				v-for="(item, index) in templateItems()"
				:key="index"
				class="decidiq-tab__item"
				data-testid="agenda-template-item-links">
				<h4>{{ item.title }}</h4>
				<CnPlaceLinks
					:modelValue="linksOf(item)"
					:editable="!saving"
					:max="maxLinks"
					@update:modelValue="(links) => save(index, links)" />
			</section>
		</template>
	</div>
</template>

<script>
import { CnNoteCard, CnPlaceLinks } from '@conduction/nextcloud-vue'
import { NcLoadingIcon } from '@nextcloud/vue'
import { saveOrThrow } from '../../utils/saveOrThrow.js'
import { objectIdLoader } from './objectIdLoader.js'
import { ensureRelationType } from './useRelationStore.js'

const TYPE = 'agenda-template'

/** The most links one template item keeps; the server enforces it too. */
const MAX_AGENDA_ITEM_LINKS = 20

export default {
	name: 'AgendaTemplateLinksTab',
	components: { CnNoteCard, CnPlaceLinks, NcLoadingIcon },

	/** @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md */
	mixins: [objectIdLoader],

	data() {
		return {
			loading: false,
			saving: false,
			error: '',
			template: null,
			maxLinks: MAX_AGENDA_ITEM_LINKS,
		}
	},

	methods: {
		/**
		 * The items of the template; a template without any has none.
		 *
		 * @return {Array<object>} The template items in order
		 * @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md
		 */
		templateItems() {
			return Array.isArray(this.template?.items) ? this.template.items : []
		},

		/** @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md */
		async load() {
			if (!this.objectId) return
			this.loading = true
			await this.run(async () => {
				this.template = (await this.store().fetchObject(TYPE, this.objectId)) || null
			}, this.t('decidiq', 'Could not load the template'))
			this.loading = false
		},

		/**
		 * The relation store of the template type.
		 *
		 * @return {object} The store
		 * @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md
		 */
		store() {
			return ensureRelationType(TYPE)
		},

		/**
		 * Run a store call and keep its failure as the message shown.
		 *
		 * @param {() => Promise<void>} call The store call
		 * @param {string} fallback The message when the failure has none
		 * @return {Promise<void>} Settles when the call ends
		 * @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md
		 */
		async run(call, fallback) {
			this.error = ''
			try {
				await call()
			} catch (e) {
				this.error = e?.response?.data?.message || e?.message || fallback
			}
		},

		/**
		 * The links of one template item; an item saved before links existed has none.
		 *
		 * @param {object} item The template item
		 * @return {Array<object>} Its links
		 * @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md
		 */
		linksOf(item) {
			return Array.isArray(item?.links) ? item.links : []
		},

		/**
		 * Save the template with the new links on one of its items. A refusal
		 * keeps the template as it was.
		 *
		 * @param {number} index The position of the item in the template
		 * @param {Array<object>} links The new list of links
		 * @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md
		 */
		async save(index, links) {
			if (!this.template || !this.templateItems()[index]) return
			this.saving = true
			const template = { ...this.template, items: this.withLinks(index, links) }
			await this.run(async () => {
				this.template = await saveOrThrow(this.store(), TYPE, template)
			}, this.t('decidiq', 'The links were not saved.'))
			this.saving = false
		},

		/**
		 * The template items with new links on one of them.
		 *
		 * @param {number} index The position of the item
		 * @param {Array<object>} links The new list of links
		 * @return {Array<object>} The items, the others as they were
		 * @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md
		 */
		withLinks(index, links) {
			return this.templateItems().map((item, at) =>
				at === index ? { ...item, links } : item,
			)
		},
	},
}
</script>
