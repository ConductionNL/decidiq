<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
 Detail widget: the links of an agenda item to places in this Nextcloud, such
 as a dashboard, a Deck board or a folder (agenda-item-links). CnPlaceLinks
 shows each link as a reference preview or a plain link, marks one the viewer
 cannot open, and edits the list. This widget saves the new list on the item;
 the server refuses a link to another site and an editor it does not allow,
 and the refusal is shown here with the links left unchanged. Only a viewer who
 may edit the item gets the add, rename and remove controls (REQ-AIL-008).

 @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md
-->
<template>
	<div class="decidiq-tab decidiq-tab--links" data-testid="agenda-item-links-tab">
		<NcLoadingIcon v-if="loading" :size="32" />

		<template v-else-if="item">
			<CnNoteCard
				v-if="error"
				type="error"
				data-testid="agenda-item-links-error">
				{{ error }}
			</CnNoteCard>
			<CnPlaceLinks
				:modelValue="links"
				:editable="mayEdit && !saving"
				:max="maxLinks"
				@update:modelValue="save" />
		</template>

		<CnNoteCard v-else-if="error" type="error">
			{{ error }}
		</CnNoteCard>
	</div>
</template>

<script>
import { CnNoteCard, CnPlaceLinks } from '@conduction/nextcloud-vue'
import { getCurrentUser } from '@nextcloud/auth'
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { NcLoadingIcon } from '@nextcloud/vue'
import { canEditAgendaItemLinks } from '../../utils/agendaItemLinks.js'
import { saveOrThrow } from '../../utils/saveOrThrow.js'
import { objectIdLoader } from './objectIdLoader.js'
import { ensureRelationType } from './useRelationStore.js'

const TYPE = 'agenda-item'

/** The most links an agenda item keeps (REQ-AIL-001-S3); the server enforces it too. */
const MAX_AGENDA_ITEM_LINKS = 20

export default {
	name: 'AgendaItemLinksTab',
	components: { CnNoteCard, CnPlaceLinks, NcLoadingIcon },

	/** @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md */
	mixins: [objectIdLoader],

	data() {
		return {
			loading: false,
			saving: false,
			error: '',
			item: null,
			// Whether the viewer may edit the item; false until the server answered.
			mayEdit: false,
			maxLinks: MAX_AGENDA_ITEM_LINKS,
		}
	},

	computed: {
		/** @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md */
		links() {
			return Array.isArray(this.item?.links) ? this.item.links : []
		},
	},

	methods: {
		/** @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md */
		async load() {
			if (!this.objectId) return
			this.loading = true
			this.error = ''
			try {
				const store = ensureRelationType(TYPE)
				this.item = (await store.fetchObject(TYPE, this.objectId)) || null
				this.mayEdit = await this.loadMayEdit(this.item)
			} catch (e) {
				this.error =
					e?.message || this.t('decidiq', 'Could not load the links')
			} finally {
				this.loading = false
			}
		},

		/**
		 * Whether the viewer may edit the item's links: the roles the server
		 * gives on its meeting, and for the member who added it the meeting's
		 * lifecycle. Any failure answers false, so a reader sees no controls.
		 *
		 * @param {object|null} item The agenda item
		 * @return {Promise<boolean>} True when the viewer may edit the links
		 * @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md#requirement-req-ail-008-whoever-may-edit-the-item-may-change-its-links
		 */
		async loadMayEdit(item) {
			const meetingId = typeof item?.meeting === 'object' ? item?.meeting?.id : item?.meeting
			if (!meetingId) return false
			const userId = getCurrentUser()?.uid || ''
			try {
				const { data: roles } = await axios.get(
					generateUrl(`/apps/decidiq/api/meetings/${meetingId}/my-roles`),
				)
				const meeting = item.submitter && item.submitter === userId
					? await ensureRelationType('meeting').fetchObject('meeting', meetingId)
					: null
				return canEditAgendaItemLinks({ roles, item, meeting, userId })
			} catch {
				return false
			}
		},

		/**
		 * Save the item with its new links. A refusal (another site, too many
		 * links, no right to edit) keeps the links the item had.
		 *
		 * @param {Array<{label: string, path: string, newTab: boolean}>} links The new list
		 * @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md
		 */
		async save(links) {
			if (!this.item) return
			this.error = ''
			this.saving = true
			try {
				const store = ensureRelationType(TYPE)
				this.item = await saveOrThrow(store, TYPE, { ...this.item, links })
			} catch (e) {
				this.error = this.saveError(e)
			} finally {
				this.saving = false
			}
		},

		/**
		 * The message to show for a refused save: the server's reason when it
		 * gave one, else a generic one.
		 *
		 * @param {Error} e The error the save threw
		 * @return {string} The message
		 * @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md
		 */
		saveError(e) {
			return (
				e?.response?.data?.message
				|| e?.message
				|| this.t('decidiq', 'The links were not saved.')
			)
		},
	},
}
</script>
