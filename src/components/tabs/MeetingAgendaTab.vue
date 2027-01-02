<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
 Sidebar tab: agenda items for a Meeting.

 A member who is not chair, secretary or admin adds an item with the
 member dialog through the guarded POST /api/agendas/{id}/items until the
 meeting opens, sees "Agenda closed" after that, withdraws their own item
 before the opening, and sees a proposal as "Proposed, waiting for the
 chair" numbered by its place after the agenda, never as 999
 (REQ-BLD-008, board DcMeeting).

 Posture: full CRUD. Meetings own their agenda items; this tab lists
 them by `meeting === parent.id` in tree order (sub-items nested under
 their parent via the additive `parentItem` field), and lets
 chair/secretary add, edit, and delete items inline. It also warns
 about missing statutory ALV items for `general_assembly` meetings and
 assembles the meeting document package (vergaderstukken). A chair,
 secretary or admin (asked of GET /api/meetings/{id}/my-roles, the same
 resolver the reorder endpoint's guard uses) can also drag rows or use
 Move up and Move down to reorder, and opens the live meeting screen from
 here. Every row opens its agenda item page, where its documents live
 (agenda-meeting-page-item-tools).
-->
<template>
	<div class="decidiq-tab decidiq-tab--agenda" data-testid="agenda-tab">
		<div class="decidiq-tab__header">
			<h3 class="decidiq-tab__title">
				{{ t('decidiq', 'Agenda') }}
				<span v-if="!loading" class="decidiq-tab__count"
					>({{ rows.length }})</span
				>
			</h3>
			<div class="decidiq-tab__header-actions">
				<NcButton
					v-if="canManage || memberAddClosed"
					data-testid="agenda-open-live"
					@click="openLive">
					<template #icon>
						<Presentation :size="20" />
					</template>
					{{ t('decidiq', 'Open live meeting') }}
				</NcButton>
				<NcButton
					v-if="canManage && !agendaIsPublished"
					data-testid="agenda-publish"
					:disabled="publishing"
					@click="publishAgenda()">
					{{ t('decidiq', 'Publish agenda') }}
				</NcButton>
				<NcButton
					v-if="canManage && agendaIsPublished"
					data-testid="agenda-revise"
					:disabled="publishing"
					@click="reviseAgenda()">
					{{ t('decidiq', 'Revise agenda') }}
				</NcButton>
				<NcButton
					v-if="canManage"
					data-testid="agenda-export-csv"
					:href="exportCsvUrl">
					{{ t('decidiq', 'Export (CSV)') }}
				</NcButton>
				<NcButton
					data-testid="agenda-assemble-package"
					:disabled="assembling"
					:aria-label="t('decidiq', 'Assemble meeting package')"
					@click="assemblePackage">
					{{
						assembling
							? t('decidiq', 'Assembling…')
							: t('decidiq', 'Assemble meeting package')
					}}
				</NcButton>
				<NcButton
					v-if="canManage"
					data-testid="agenda-copy-items"
					@click="openCopy">
					<template #icon>
						<ContentCopy :size="20" />
					</template>
					{{ t('decidiq', 'Add from template or meeting') }}
				</NcButton>
				<NcButton
					v-if="canManage && rawRows.length > 0"
					data-testid="agenda-save-template"
					:disabled="savingTemplate"
					@click="saveAsTemplate">
					{{ t('decidiq', 'Save as template') }}
				</NcButton>
				<NcButton
					variant="primary"
					data-testid="agenda-add-item"
					:aria-label="t('decidiq', 'Add agenda item')"
					:disabled="memberAddClosed"
					@click="openAdd">
					<template #icon>
						<Plus :size="20" />
					</template>
					{{ t('decidiq', 'Add agenda item') }}
				</NcButton>
			</div>
		</div>

		<CnNoteCard
			v-if="error"
			type="error"
			:title="t('decidiq', 'Could not load agenda items')">
			{{ error }}
		</CnNoteCard>

		<CnNoteCard
			v-if="memberAddClosed"
			type="info"
			data-testid="agenda-closed"
			:title="t('decidiq', 'Agenda closed: the meeting has opened')">
			{{
				t('decidiq', 'The meeting has started; ask the chair to add the item')
			}}
		</CnNoteCard>

		<CnNoteCard
			v-if="memberError"
			type="error"
			data-testid="agenda-member-error"
			:title="t('decidiq', 'The agenda was not changed')">
			{{ memberError }}
		</CnNoteCard>

		<CnNoteCard
			v-if="missingStatutory.length > 0"
			type="warning"
			data-testid="statutory-items-warning"
			:title="t('decidiq', 'Missing statutory ALV agenda items')">
			<p>
				{{
					t(
						'decidiq',
						'This general assembly agenda is missing legally required items:',
					)
				}}
			</p>
			<ul class="decidiq-tab__statutory-list">
				<li v-for="required in missingStatutory" :key="required.id">
					{{ t('decidiq', required.label) }}
				</li>
			</ul>
		</CnNoteCard>

		<p
			v-if="agendaPublishedOn"
			class="decidiq-tab__muted"
			data-testid="agenda-published-on">
			{{
				t('decidiq', 'Agenda published on {date}', {
					date: agendaPublishedOn,
				})
			}}
		</p>

		<AccessibilityGateDialog
			v-if="accessibilityGate"
			:mode="accessibilityGate.mode"
			:documents="accessibilityGate.documents"
			@close="accessibilityGate = null"
			@confirm="answerAccessibilityGate" />

		<CnNoteCard
			v-if="publishError"
			type="error"
			data-testid="agenda-publish-error"
			:title="t('decidiq', 'Could not publish the agenda')">
			{{ publishError }}
		</CnNoteCard>

		<CnNoteCard
			v-if="reorderError"
			type="error"
			data-testid="agenda-reorder-error"
			:title="t('decidiq', 'Could not save the new order')">
			{{ reorderError }}
		</CnNoteCard>

		<CnNoteCard
			v-if="packageError"
			type="error"
			:title="t('decidiq', 'Package assembly failed')">
			{{ packageError }}
		</CnNoteCard>

		<CnNoteCard
			v-if="packageResult"
			type="success"
			data-testid="agenda-package-result"
			:title="t('decidiq', 'Meeting package assembled')">
			<p>{{ packageResult.message }}</p>
			<a
				v-if="packageResult.path"
				:href="packageFolderUrl"
				target="_blank"
				rel="noopener noreferrer">
				{{ t('decidiq', 'Open package folder') }}
			</a>
		</CnNoteCard>

		<CnDataTable
			:columns="columns"
			:rows="rows"
			:loading="loading"
			rowKey="id"
			:emptyText="t('decidiq', 'No agenda items yet for this meeting.')"
			:loadingText="t('decidiq', 'Loading agenda…')"
			@rowClick="onRowClick">
			<template #column-orderNumber="{ row }">
				<span
					class="decidiq-tab__order"
					:class="{
						'decidiq-tab__order--draggable':
							canManage && !isClosedPlaceholder(row),
					}"
					:draggable="canManage && !isClosedPlaceholder(row)"
					:data-testid="`agenda-drag-${row.id}`"
					@click.stop
					@dragstart="onDragStart($event, row)"
					@dragover.prevent
					@drop.prevent="onDrop(row)">
					<DragVertical
						v-if="canManage && !isClosedPlaceholder(row)"
						:size="16"
						class="decidiq-tab__drag-handle" />
					{{ shownOrderNumber(row) }}
				</span>
			</template>
			<template #column-titleDisplay="{ row, value }">
				<span @dragover.prevent @drop.prevent="onDrop(row)">{{
					value
				}}</span>
				<span
					v-if="isProposed(row)"
					class="decidiq-tab__proposed-badge"
					:data-testid="`agenda-proposed-${row.id}`">
					{{ t('decidiq', 'Proposed, waiting for the chair') }}
				</span>
				<span
					v-if="annotationCount(row.id) > 0"
					class="decidiq-tab__annotation-badge"
					:data-testid="`agenda-annotation-count-${row.id}`">
					{{
						n(
							'decidiq',
							'{count} note',
							'{count} notes',
							annotationCount(row.id),
							{ count: annotationCount(row.id) },
						)
					}}
				</span>
				<CnPlaceLinks
					v-if="rowLinks(row).length > 0"
					class="decidiq-tab__item-links"
					:data-testid="`agenda-item-links-${row.id}`"
					:modelValue="rowLinks(row)"
					:references="linkReferences"
					:previews="false"
					:resolveReferences="false" />
			</template>
			<template #row-actions="{ row }">
				<CnRowActions
					v-if="!isClosedPlaceholder(row)"
					:row="row"
					:actions="rowActions" />
			</template>
		</CnDataTable>

		<CnFormDialog
			v-if="formOpen"
			ref="formDialog"
			:schema="agendaSchema"
			:item="editTarget"
			:dialogTitle="
				editTarget
					? t('decidiq', 'Edit agenda item')
					: t('decidiq', 'Add agenda item')
			"
			:excludeFields="excludedFields"
			@confirm="onConfirm"
			@close="closeForm">
			<!-- #1393: the fields the selected type declares, written into
			     typeFields. The schema form skips `typeFields` (a free object),
			     so the inputs come from the type, not the schema. -->
			<template #after-fields>
				<AgendaItemTypeFields
					v-model="formTypeFields"
					:type="formItemType" />
			</template>
		</CnFormDialog>

		<CnNoteCard
			v-if="copyNotice"
			type="success"
			data-testid="agenda-copy-notice"
			:title="copyNotice" />

		<AgendaCopyDialog
			v-if="copyOpen"
			:templates="agendaTemplates"
			:defaultTemplateId="defaultTemplateId"
			:meetings="earlierMeetings"
			:bodyNames="earlierMeetingBodies"
			:meetingItems="copySourceItems"
			:busy="copying"
			:error="copyError"
			@pickMeeting="loadCopySource"
			@submit="addCopies"
			@close="copyOpen = false" />

		<ProposeAgendaItemDialog
			v-if="memberAddOpen"
			member
			@submit="submitMemberItem"
			@close="memberAddOpen = false" />

		<CnDeleteDialog
			v-if="deleteTarget"
			ref="deleteDialog"
			:item="deleteTarget"
			nameField="title"
			:dialogTitle="t('decidiq', 'Delete agenda item')"
			@confirm="confirmDelete"
			@close="deleteTarget = null" />
	</div>
</template>

<script>
import {
	CnDataTable,
	CnDeleteDialog,
	CnFormDialog,
	CnNoteCard,
	CnPlaceLinks,
	CnRowActions,
	resolvePlaceReferences,
} from '@conduction/nextcloud-vue'
import { getCurrentUser } from '@nextcloud/auth'
import { generateUrl } from '@nextcloud/router'
import { NcButton } from '@nextcloud/vue'
import ArrowDown from 'vue-material-design-icons/ArrowDown.vue'
import ArrowUp from 'vue-material-design-icons/ArrowUp.vue'
import ContentCopy from 'vue-material-design-icons/ContentCopy.vue'
import DragVertical from 'vue-material-design-icons/DragVertical.vue'
import EyeOutline from 'vue-material-design-icons/EyeOutline.vue'
import Gavel from 'vue-material-design-icons/Gavel.vue'
import Pencil from 'vue-material-design-icons/Pencil.vue'
import Plus from 'vue-material-design-icons/Plus.vue'
import Presentation from 'vue-material-design-icons/Presentation.vue'
import TrashCanOutline from 'vue-material-design-icons/TrashCanOutline.vue'
import Undo from 'vue-material-design-icons/Undo.vue'
import AccessibilityGateDialog from '../../dialogs/AccessibilityGateDialog.vue'
import AgendaCopyDialog from '../../dialogs/AgendaCopyDialog.vue'
import ProposeAgendaItemDialog from '../../dialogs/ProposeAgendaItemDialog.vue'
import AgendaItemTypeFields from '../AgendaItemTypeFields.vue'
import {
	buildAgendaTree,
	canManageAgenda,
	dropAgendaItem,
	flattenTree,
	missingStatutoryItems,
	moveAgendaItem,
} from '../../services/agendaRules.js'
import { useAnnotationStore } from '../../store/annotation.js'
import {
	itemsFromMeeting,
	itemsFromTemplate,
	nextOrderNumber,
	refId,
	templateFromItems,
} from '../../utils/agendaCopy.js'
import {
	agendaKindDisplay,
	findItemType,
	itemTypeNameIndex,
	missingRequiredTypeFields,
	typeFieldInputs,
} from '../../utils/agendaItemTypeFields.js'
import {
	agendaOpenToMembers,
	isProposed,
	mayWithdraw,
	memberItemBody,
	onAgenda,
	shownOrderNumber,
	withProposalsLast,
} from '../../utils/agendaProposals.js'
import {
	exportAgendaPath,
	isAgendaPublished,
	publishAgendaPath,
	publishedOn,
	reviseAgendaPath,
} from '../../utils/agendaPublication.js'
import { countOf } from '../../utils/annotations.js'
import {
	isClosedPlaceholder,
	withClosedPlaceholders,
} from '../../utils/closedAgendaPlaceholders.js'
import { gateRefusal } from '../../utils/documentAccessibility.js'
import { formalityUrl } from '../../utils/formalities.js'
import { readRequestHeaders } from '../../utils/requestHeaders.js'
import { saveOrThrow } from '../../utils/saveOrThrow.js'
import { acceptedOrThrow, postJson, putJson } from './jsonRequests.js'
import { ensureRelationType } from './useRelationStore.js'

/**
 * Agenda items in tree order, sub-items marked under their parent.
 *
 * @param {Array<object>|null} items The meeting's agenda items.
 * @return {Array<object>} The rows.
 */
function agendaRows(items) {
	// Tree order: sub-items (`parentItem`) nest under their parent;
	// flattened parent→children order with a nesting indicator.
	return flattenTree(buildAgendaTree(items || [])).map((item) => ({
		...item,
		titleDisplay: item.parentItem ? `↳ ${item.title}` : item.title,
	}))
}

/**
 * The templates and the most recent meetings the copy dialog offers.
 *
 * @return {Promise<Array>} The templates and the meetings.
 */
function fetchCopySources() {
	return Promise.all([
		ensureRelationType('agenda-template').fetchCollection('agenda-template', {
			_limit: 200,
		}),
		ensureRelationType('meeting').fetchCollection('meeting', {
			_order: JSON.stringify({ scheduledDate: 'desc' }),
			_limit: 100,
		}),
	])
}

/**
 * The names of the bodies of the given meetings, by body id. A body that
 * cannot be read has no name, so its meetings show title and date only.
 *
 * @param {Array<object>} meetings The meetings.
 * @return {Promise<{[key: string]: string}>} The names by body id.
 */
async function bodyNamesOf(meetings) {
	const ids = [...new Set(meetings.map((m) => refId(m.governanceBody)))].filter(Boolean)
	const store = ensureRelationType('governance-body')
	const names = {}
	await Promise.all(
		ids.map(async (id) => {
			try {
				const body = await store.fetchObject('governance-body', id)
				if (body?.name) names[id] = body.name
			} catch {
				// An unreadable body leaves the label without its name.
			}
		}),
	)
	return names
}

/**
 * The agenda items of an earlier meeting, in order.
 *
 * @param {string} meetingId The earlier meeting.
 * @return {Promise<Array<object>>} Its items.
 */
async function fetchMeetingAgenda(meetingId) {
	const items = await ensureRelationType('agenda-item').fetchCollection(
		'agenda-item',
		{
			meeting: meetingId,
			_order: JSON.stringify({ orderNumber: 'asc' }),
			_limit: 200,
		},
	)
	return (items || []).filter((i) => refId(i.meeting) === meetingId)
}

/**
 * Ask the server to assemble a meeting's document package.
 *
 * @param {string} meetingId The meeting.
 * @return {Promise<object>} The package answer.
 * @throws {Error} With the server's message when it refused.
 */
async function assembledPackage(meetingId) {
	const response = await postJson(
		`/apps/decidiq/api/meetings/${meetingId}/package`,
	)
	const payload = await response.json()
	if (!response.ok || payload?.success === false) {
		throw new Error(payload?.message || '')
	}
	return payload
}

/**
 * The starting state of "Add from template or meeting" (agenda-templates-and-copy).
 *
 * @return {object} The copy dialog's data.
 * @spec openspec/specs/agenda-management/spec.md
 */
function copyState() {
	return {
		copyOpen: false,
		copying: false,
		copyError: '',
		copyNotice: '',
		agendaTemplates: [],
		defaultTemplateId: '',
		earlierMeetings: [],
		earlierMeetingBodies: {},
		copySourceId: '',
		copySourceItems: [],
		savingTemplate: false,
	}
}

export default {
	name: 'MeetingAgendaTab',
	components: {
		AccessibilityGateDialog,
		AgendaCopyDialog,
		AgendaItemTypeFields,
		ContentCopy,
		CnDataTable,
		CnDeleteDialog,
		CnFormDialog,
		CnNoteCard,
		CnPlaceLinks,
		CnRowActions,
		DragVertical,
		NcButton,
		Plus,
		Presentation,
		ProposeAgendaItemDialog,
	},

	props: {
		objectId: { type: [String, Number], default: '' },
	},

	data() {
		return {
			loading: false,
			error: '',
			rawRows: [],
			// Stored link path → its reference as the viewer resolves it, for
			// every row at once (agenda-item-links REQ-AIL-005).
			linkReferences: {},
			// Agenda item id → annotations the caller may see on its papers
			// (document-annotations, REQ-ANN-005), one request per meeting.
			annotationCounts: {},
			meeting: null,
			agendaSchema: null,
			// uuid → name for the agenda-item types this instance has configured.
			// Empty is a valid state, not a failure: an instance that seeds no
			// types shows the coarse enum and nothing breaks.
			itemTypeNames: {},
			// The configured agenda-item types themselves, for their `fields`.
			itemTypes: [],
			// The type picked in the open form, and the answers to its fields.
			formType: null,
			formTypeFields: {},
			unwatchFormType: null,
			formOpen: false,
			editTarget: null,
			deleteTarget: null,
			assembling: false,
			packageResult: null,
			packageError: '',
			// The caller's presiding roles on this meeting, from the server.
			// Null until answered: the tools stay hidden rather than flash.
			myRoles: null,
			dragId: null,
			reorderError: '',
			publishing: false,
			publishError: '',
			// The accessibility check held the publication back: {mode, documents}.
			accessibilityGate: null,
			// Add from template or meeting (agenda-templates-and-copy).
			...copyState(),
			// A member's add through the guarded route (REQ-BLD-008).
			memberAddOpen: false,
			memberError: '',
		}
	},

	computed: {
		/**
		 * When the current agenda was published, or ''.
		 *
		 * @spec openspec/specs/agenda-publication/spec.md#requirement-req-apim-001-publishing-the-agenda-invites-the-members
		 * @return {string}
		 */
		agendaPublishedOn() {
			return publishedOn(this.meeting)
		},

		/**
		 * Where the agenda downloads as CSV.
		 *
		 * @spec openspec/specs/agenda-publication/spec.md
		 */
		exportCsvUrl() {
			return generateUrl(exportAgendaPath(this.objectId))
		},

		/**
		 * True while a published agenda has not been opened for revision;
		 * the Publish button then gives way to Revise agenda.
		 *
		 * @spec openspec/specs/agenda-publication/spec.md
		 */
		agendaIsPublished() {
			return isAgendaPublished(this.meeting)
		},

		/**
		 * Agenda rows, with the Type column resolved against the configured
		 * kinds.
		 *
		 * Computed rather than stored so the column fills in when the type names
		 * arrive, without the agenda blocking on that fetch.
		 *
		 * @return {Array<object>} The rows to render.
		 *
		 * @spec openspec/specs/questions-as-agenda-items/spec.md
		 */
		rows() {
			return this.rawRows.map((item) => ({
				...item,
				kindDisplay: agendaKindDisplay(this.itemTypeNames, item),
				formalityDisplay: this.formalityLabel(item),
			}))
		},

		/** @spec openspec/specs/relation-tab-ui/spec.md */
		columns() {
			return [
				{
					key: 'orderNumber',
					label: this.t('decidiq', '#'),
					width: '60px',
				},
				{ key: 'titleDisplay', label: this.t('decidiq', 'Title') },
				// The CONFIGURABLE kind, not the coarse enum. Since
				// questions-as-agenda-items collapsed oral questions and
				// interpellation requests into agenda items, `itemType`
				// (informational/discussion/decision) would render every one of
				// them as "discussion" and the column would stop telling a clerk
				// anything. `kindDisplay` falls back to `itemType` for an item
				// whose type is unset, so an instance that seeds no types reads
				// exactly as it did before.
				{ key: 'kindDisplay', label: this.t('decidiq', 'Type') },
				{
					key: 'estimatedDuration',
					label: this.t('decidiq', 'Duration (min)'),
				},
				{ key: 'formalityDisplay', label: this.t('decidiq', 'Formality') },
			]
		},

		/**
		 * Whether the caller may reorder and open the live screen.
		 *
		 * @return {boolean} True for chair, secretary or admin.
		 * @spec openspec/specs/agenda-management/spec.md#requirement-req-amp-002-a-chair-or-secretary-reorders-the-agenda-on-the-meeting-page
		 */
		canManage() {
			return canManageAgenda(this.myRoles)
		},

		/**
		 * Whether adding is closed to this caller: a member, once the meeting has opened.
		 *
		 * @return {boolean}
		 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
		 */
		memberAddClosed() {
			return (
				!this.canManage
				&& this.meeting !== null
				&& !agendaOpenToMembers(this.meeting.lifecycle)
			)
		},

		/**
		 * The signed-in user, to offer Withdraw on their own items.
		 *
		 * @return {string}
		 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
		 */
		currentUserId() {
			return getCurrentUser()?.uid || ''
		},

		/** @spec openspec/specs/agenda-management/spec.md */
		missingStatutory() {
			return missingStatutoryItems(this.meeting?.meetingType || '', this.rows)
		},

		/** @spec openspec/specs/agenda-management/spec.md */
		packageFolderUrl() {
			if (!this.packageResult?.path) return ''
			return (
				generateUrl('/apps/files')
				+ '?dir='
				+ encodeURIComponent(this.packageResult.path)
			)
		},

		/** @spec openspec/specs/relation-tab-ui/spec.md */
		rowActions() {
			return [
				{
					label: this.t('decidiq', 'Open'),
					icon: EyeOutline,
					handler: (row) => this.openItem(row),
				},
				{
					label: this.t('decidiq', 'Move up'),
					icon: ArrowUp,
					visible: () => this.canManage,
					handler: (row) => this.moveItem(row, -1),
				},
				{
					label: this.t('decidiq', 'Move down'),
					icon: ArrowDown,
					visible: () => this.canManage,
					handler: (row) => this.moveItem(row, 1),
				},
				...this.formalityActions(),
				{
					label: this.t('decidiq', 'Withdraw'),
					icon: Undo,
					visible: (row) =>
						!this.canManage
						&& mayWithdraw(row, { userId: this.currentUserId, lifecycle: this.meeting?.lifecycle }),

					handler: (row) => this.withdrawItem(row),
				},
				{
					label: this.t('decidiq', 'Edit'),
					icon: Pencil,
					visible: () => this.canManage,
					handler: (row) => this.openEdit(row),
				},
				{
					label: this.t('decidiq', 'Delete'),
					icon: TrashCanOutline,
					destructive: true,
					visible: () => this.canManage,
					handler: (row) => {
						this.deleteTarget = { ...row }
					},
				},
			]
		},

		/**
		 * The type picked in the open form, whose `fields` the form renders.
		 *
		 * @return {?object} The AgendaItemType, or null.
		 * @spec openspec/specs/questions-as-agenda-items/spec.md
		 */
		formItemType() {
			return findItemType(this.itemTypes, this.formType)
		},

		/** @spec openspec/specs/relation-tab-ui/spec.md */
		excludedFields() {
			// Hide system / parent-link fields — we set `meeting` ourselves.
			return ['id', 'uuid', 'meeting', 'created', 'updated']
		},
	},

	watch: {
		objectId: {
			immediate: true,
			/** @spec openspec/specs/relation-tab-ui/spec.md */
			handler() {
				this.refresh()
				this.loadMyRoles()
			},
		},
	},

	methods: {
		/** @spec openspec/specs/agenda-management/spec.md */
		async refresh() {
			if (!this.objectId) return
			this.loading = true
			this.error = ''
			try {
				const [items, closedItems] = await Promise.all([
					this.fetchAgendaItems(),
					this.fetchClosedItems(),
				])
				this.rawRows = agendaRows(
					withClosedPlaceholders(
						withProposalsLast(items),
						closedItems,
						this.t('decidiq', 'Closed item'),
					),
				)
				// Not awaited: the badges are a hint, the agenda is the page.
				this.loadAnnotationCounts()
				this.loadLinkReferences()
				await this.loadMeeting()
			} catch (e) {
				this.error =
					e?.message || this.t('decidiq', 'Failed to load agenda.')
			} finally {
				this.loading = false
			}
		},

		/**
		 * The meeting's agenda items, reading the agenda-item schema first
		 * when it is not known yet, and starting the item-type names once the
		 * items are in.
		 *
		 * @return {Promise<Array<object>>} The items.
		 */
		async fetchAgendaItems() {
			const store = ensureRelationType('agenda-item')
			if (!this.agendaSchema)
				this.agendaSchema = await store.fetchSchema('agenda-item')
			const items = await store.fetchCollection('agenda-item', {
				meeting: this.objectId,
				_order: JSON.stringify({ orderNumber: 'asc' }),
				_limit: 100,
			})
			// 🔴 NOT AWAITED. The Type column is a label; the agenda is the
			// page. Awaiting this put one more object-list query in front of
			// every render, and on a loaded instance those cost about a
			// second each. `rows` is computed, so the names appear as soon as
			// they arrive and the agenda never waits for them.
			this.loadItemTypes()
			return items
		},

		/**
		 * The closed items of this meeting the caller may not read, number
		 * only. A failure leaves the gaps as they are: the agenda the caller
		 * may read still renders.
		 *
		 * @return {Promise<Array<object>>} The server's `closedItems`, or none.
		 * @spec openspec/changes/archive/2026-11-26-agenda-item-confidential-papers/specs/agenda-item-confidentiality/spec.md#requirement-req-acp-005-a-non-public-item-stays-out-of-the-pack-and-the-public-site
		 */
		async fetchClosedItems() {
			try {
				const response = await fetch(
					generateUrl(
						`/apps/decidiq/api/meetings/${this.objectId}/closed-items`,
					),
					{
						headers: {
							requesttoken: OC.requestToken,
							Accept: 'application/json',
						},
					},
				)
				if (!response.ok) return []
				const payload = await response.json()
				return Array.isArray(payload?.closedItems) ? payload.closedItems : []
			} catch {
				return []
			}
		},

		/**
		 * @param {?object} row An agenda row.
		 * @return {boolean} Whether it holds the place of a hidden closed item.
		 * @spec openspec/changes/archive/2026-11-26-agenda-item-confidential-papers/specs/agenda-item-confidentiality/spec.md#requirement-req-acp-005-a-non-public-item-stays-out-of-the-pack-and-the-public-site
		 */
		isClosedPlaceholder(row) {
			return isClosedPlaceholder(row)
		},

		/**
		 * The rows that are real agenda items, without placeholders, for reordering.
		 *
		 * @return {Array<object>} The rows.
		 * @spec openspec/changes/archive/2026-11-26-agenda-item-confidential-papers/specs/agenda-item-confidentiality/spec.md#requirement-req-acp-005-a-non-public-item-stays-out-of-the-pack-and-the-public-site
		 */
		orderableRows() {
			return onAgenda(this.rawRows).filter((row) => !isClosedPlaceholder(row))
		},

		/**
		 * Read the annotation counts of this meeting's agenda items in one
		 * request. The server counts only what the caller may see; a failure
		 * leaves no badges.
		 *
		 * @spec openspec/changes/archive/2026-11-29-document-annotations/specs/document-annotations/spec.md#requirement-req-ann-005-annotation-counts-on-agenda-item-rows
		 */
		async loadAnnotationCounts() {
			this.annotationCounts = {
				...(await useAnnotationStore().loadCounts(this.objectId)),
			}
		},

		/**
		 * @param {string} itemId The agenda item.
		 * @return {number} Its annotation count, 0 for none.
		 * @spec openspec/changes/archive/2026-11-29-document-annotations/specs/document-annotations/spec.md#requirement-req-ann-005-annotation-counts-on-agenda-item-rows
		 */
		annotationCount(itemId) {
			return countOf(this.annotationCounts, itemId)
		},

		/**
		 * The links of an agenda row, shown as plain links under its title so
		 * a member sees where the item is discussed from.
		 *
		 * @param {object} row The agenda row.
		 * @return {Array<{label: string, path: string, newTab: boolean}>} Its links, none when it has none.
		 * @spec openspec/specs/agenda-item-links/spec.md
		 */
		rowLinks(row) {
			return Array.isArray(row?.links) ? row.links : []
		},

		/**
		 * Resolve the links of every row in one request, as the viewer, so a
		 * link the viewer may not open is marked "No access" and a link without
		 * a label shows its title. A failed request leaves the links plain.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/agenda-item-links/specs/agenda-item-links/spec.md#requirement-req-ail-005-a-link-grants-no-access-to-its-target
		 */
		async loadLinkReferences() {
			const paths = this.rawRows.flatMap((row) =>
				this.rowLinks(row).map((link) => link.path),
			)
			if (paths.length === 0) {
				this.linkReferences = {}
				return
			}
			try {
				this.linkReferences = await resolvePlaceReferences(paths)
			} catch {
				this.linkReferences = {}
			}
		},

		/**
		 * Fetch the configured agenda-item types, so the Type column can name
		 * the kind an item actually is.
		 *
		 * Fail-soft on purpose: a fetch that throws leaves the map empty, every
		 * row falls back to `itemType`, and the agenda still renders. An empty
		 * agenda-item-type collection is the normal state of an instance that
		 * has seeded no example set, so it must not read as an error.
		 *
		 * @spec openspec/specs/questions-as-agenda-items/spec.md
		 */
		async loadItemTypes() {
			try {
				const typeStore = ensureRelationType('agenda-item-type')
				const types = await typeStore.fetchCollection('agenda-item-type', {
					_limit: 200,
				})
				this.itemTypeNames = itemTypeNameIndex(types)
				this.itemTypes = types || []
			} catch {
				this.itemTypeNames = {}
				this.itemTypes = []
			}
		},

		/**
		 * Open the copy dialog with the templates, the template the meeting's
		 * type names, and the other meetings of the same body.
		 *
		 * @spec openspec/specs/agenda-builder/spec.md#requirement-req-atc-001-start-an-agenda-from-a-template
		 */
		async openCopy() {
			this.openCopyDialog()
			try {
				await this.loadCopyChoices()
			} catch (e) {
				this.copyError =
					e?.message
					|| this.t(
						'decidiq',
						'Could not load the templates and meetings.',
					)
			}
		},

		/**
		 * Open the copy dialog with nothing picked and no message.
		 *
		 * @return {void}
		 */
		openCopyDialog() {
			this.copyError = ''
			this.copyNotice = ''
			this.copySourceId = ''
			this.copySourceItems = []
			this.copyOpen = true
		},

		/**
		 * Read what the copy dialog offers: the templates, the earlier meetings
		 * of this body with their body names, and the template the meeting's
		 * type names.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/agenda-builder/spec.md#requirement-req-atc-002-copy-items-or-a-whole-agenda-from-an-earlier-meeting
		 */
		async loadCopyChoices() {
			const [templates, meetings] = await fetchCopySources()
			this.agendaTemplates = templates || []
			this.earlierMeetings = this.sameBodyMeetings(meetings)
			this.earlierMeetingBodies = await bodyNamesOf(this.earlierMeetings)
			await this.loadDefaultTemplate()
		},

		/**
		 * The other meetings of this meeting's body, or every other meeting
		 * when it names no body.
		 *
		 * @param {Array<object>|null} meetings The meetings read.
		 * @return {Array<object>} The meetings to offer.
		 */
		sameBodyMeetings(meetings) {
			const body = refId(this.meeting?.governanceBody)
			return (meetings || []).filter(
				(m) =>
					refId(m) !== String(this.objectId)
					&& (!body || refId(m.governanceBody) === body),
			)
		},

		/**
		 * Preselect the template the meeting's type names, when it has a type.
		 *
		 * @return {Promise<void>}
		 */
		async loadDefaultTemplate() {
			const typeId = refId(this.meeting?.type)
			if (!typeId) return
			const type = await ensureRelationType('meeting-type').fetchObject(
				'meeting-type',
				typeId,
			)
			this.defaultTemplateId = refId(type?.defaultAgendaTemplate)
		},

		/**
		 * Load the agenda of the meeting picked in the copy dialog.
		 *
		 * @param {string} meetingId The earlier meeting
		 * @spec openspec/specs/agenda-builder/spec.md#requirement-req-atc-002-copy-items-or-a-whole-agenda-from-an-earlier-meeting
		 */
		async loadCopySource(meetingId) {
			this.copySourceId = meetingId || ''
			this.copySourceItems = []
			if (!meetingId) return
			try {
				this.copySourceItems = await fetchMeetingAgenda(meetingId)
			} catch (e) {
				this.copyError =
					e?.message || this.t('decidiq', 'Could not load that agenda.')
			}
		},

		/**
		 * Write the template's items, or the picked items of the earlier
		 * meeting, after the last item of this agenda.
		 *
		 * @param {object} choice What the dialog submitted
		 * @spec openspec/specs/agenda-builder/spec.md#requirement-req-atc-001-start-an-agenda-from-a-template
		 * @spec openspec/specs/agenda-builder/spec.md#requirement-req-atc-002-copy-items-or-a-whole-agenda-from-an-earlier-meeting
		 */
		async addCopies(choice) {
			const meetingId = String(this.objectId)
			const startAt = nextOrderNumber(onAgenda(this.rawRows))
			const items =
				choice.source === 'template'
					? itemsFromTemplate(choice.template, meetingId, startAt)
					: itemsFromMeeting(this.copySourceItems, {
							fromMeetingId: choice.meetingId,
							meetingId,
							startAt,
							pickedIds: choice.itemIds,
						})
			this.copying = true
			this.copyError = ''
			try {
				const store = ensureRelationType('agenda-item')
				for (const item of items) {
					await saveOrThrow(store, 'agenda-item', item)
				}
				this.copyOpen = false
				this.copyNotice = this.t('decidiq', 'Agenda items added: {count}.', {
					count: items.length,
				})
				await this.refresh()
			} catch (e) {
				this.copyError =
					e?.message
					|| this.t('decidiq', 'The agenda items could not be added.')
			} finally {
				this.copying = false
			}
		},

		/**
		 * Save this agenda as a template named after the meeting.
		 *
		 * @spec openspec/specs/agenda-builder/spec.md#requirement-req-atc-001-start-an-agenda-from-a-template
		 */
		async saveAsTemplate() {
			this.savingTemplate = true
			this.copyError = ''
			this.copyNotice = ''
			try {
				const name =
					this.meeting?.title || this.t('decidiq', 'Agenda template')
				await saveOrThrow(
					ensureRelationType('agenda-template'),
					'agenda-template',
					templateFromItems(name, onAgenda(this.rawRows)),
				)
				this.copyNotice = this.t(
					'decidiq',
					'The agenda was saved as the template {name}. Rename it under Agenda templates in the settings.',
					{ name },
				)
			} catch (e) {
				this.error =
					e?.message
					|| this.t('decidiq', 'The template could not be saved.')
			} finally {
				this.savingTemplate = false
			}
		},

		/**
		 * Fetch the parent meeting (for `meetingType` — statutory ALV check).
		 * Fail-soft: the agenda list renders even when the meeting cannot load.
		 *
		 * @spec openspec/specs/agenda-management/spec.md
		 */
		async loadMeeting() {
			try {
				const meetingStore = ensureRelationType('meeting')
				this.meeting = await meetingStore.fetchObject(
					'meeting',
					this.objectId,
				)
			} catch (e) {
				console.error('[decidiq] MeetingAgendaTab meeting fetch failed', e)
			}
		},

		/**
		 * Assemble the meeting document package (vergaderstukken) via
		 * POST /api/meetings/{id}/package and surface the folder link.
		 *
		 * @spec openspec/specs/agenda-management/spec.md
		 */
		async assemblePackage() {
			this.assembling = true
			this.packageError = ''
			this.packageResult = null
			try {
				this.packageResult = await assembledPackage(this.objectId)
			} catch (e) {
				this.packageError =
					e?.message || this.t('decidiq', 'Package assembly failed.')
			} finally {
				this.assembling = false
			}
		},

		/**
		 * Ask the server which presiding roles the caller holds on this
		 * meeting. Fail-closed: any error leaves the tools hidden, and the
		 * reorder endpoint would refuse the call anyway.
		 *
		 * @spec openspec/specs/agenda-management/spec.md#requirement-req-amp-001-the-meeting-page-asks-the-server-for-the-callers-meeting-roles
		 */
		async loadMyRoles() {
			this.myRoles = null
			if (!this.objectId) return
			try {
				const response = await fetch(
					generateUrl(
						`/apps/decidiq/api/meetings/${this.objectId}/my-roles`,
					),
					{ headers: readRequestHeaders() },
				)
				if (!response.ok) return
				this.myRoles = await response.json()
			} catch {
				// Fail closed: without an answer the tools stay hidden.
				this.myRoles = null
			}
		},

		/**
		 * @param {object} row Agenda row.
		 * @spec openspec/specs/agenda-management/spec.md#requirement-req-amp-003-every-agenda-row-opens-its-item-page
		 */
		openItem(row) {
			this.$router.push({ name: 'AgendaItemDetail', params: { id: row.id } })
		},

		/**
		 * Publish the agenda: the server records the version and the
		 * convocation and invites every member. Then reload the meeting so
		 * the published date shows. A publication the accessibility check
		 * holds back opens the gate dialog instead.
		 *
		 * @param {object} [answer] The answer to the accessibility check, when publishing again.
		 * @spec openspec/specs/agenda-publication/spec.md#requirement-req-apim-001-publishing-the-agenda-invites-the-members
		 */
		async publishAgenda(answer) {
			this.publishError = ''
			this.publishing = true
			try {
				const response = await postJson(
					publishAgendaPath(this.objectId),
					answer,
				)
				if (response.status === 409) {
					const data = await response.json().catch(() => ({}))
					const refusal = gateRefusal(409, data)
					if (refusal) {
						this.accessibilityGate = refusal
						return
					}
					throw new Error(data?.message || '')
				}
				await acceptedOrThrow(response)
				await this.loadMeeting()
			} catch (e) {
				this.publishError =
					e?.message || this.t('decidiq', 'The agenda was not published.')
			} finally {
				this.publishing = false
			}
		},

		/**
		 * Open the published agenda for revision, so it can be edited and published again.
		 *
		 * @spec openspec/specs/agenda-publication/spec.md
		 */
		async reviseAgenda() {
			this.publishError = ''
			this.publishing = true
			try {
				await acceptedOrThrow(await putJson(reviseAgendaPath(this.objectId)))
				await this.loadMeeting()
			} catch (e) {
				this.publishError = e?.message || String(e)
			} finally {
				this.publishing = false
			}
		},

		/**
		 * Publish again with the publisher's answer to the accessibility check.
		 *
		 * @param {object} answer `accessibilityAcknowledged` or `accessibilityOverride`.
		 * @spec openspec/changes/archive/2026-11-20-document-accessibility-check/specs/document-accessibility-check/spec.md#requirement-req-003-publication-gate-on-failing-documents-with-recorded-override
		 */
		answerAccessibilityGate(answer) {
			this.accessibilityGate = null
			this.publishAgenda(answer)
		},

		/** @spec openspec/specs/agenda-management/spec.md#requirement-req-amp-004-the-meeting-page-links-the-live-meeting-screen */
		openLive() {
			this.$router.push({ name: 'LiveMeeting', params: { id: this.objectId } })
		},

		/**
		 * @param {object} row Agenda row.
		 * @param {number} delta -1 for up, 1 for down.
		 * @spec openspec/specs/agenda-management/spec.md#requirement-req-amp-002-a-chair-or-secretary-reorders-the-agenda-on-the-meeting-page
		 */
		moveItem(row, delta) {
			if (isClosedPlaceholder(row)) return
			const ids = moveAgendaItem(
				buildAgendaTree(this.orderableRows()),
				row.id,
				delta,
			)
			if (ids) this.persistOrder(ids)
		},

		/**
		 * @param {DragEvent} event The drag event.
		 * @param {object} row Agenda row being dragged.
		 * @spec openspec/specs/agenda-management/spec.md#requirement-req-amp-002-a-chair-or-secretary-reorders-the-agenda-on-the-meeting-page
		 */
		onDragStart(event, row) {
			if (!this.canManage) return
			this.dragId = row.id
			if (event?.dataTransfer) {
				event.dataTransfer.effectAllowed = 'move'
				event.dataTransfer.setData('text/plain', String(row.id))
			}
		},

		/**
		 * @param {object} row Agenda row the dragged item was dropped on.
		 * @spec openspec/specs/agenda-management/spec.md#requirement-req-amp-002-a-chair-or-secretary-reorders-the-agenda-on-the-meeting-page
		 */
		onDrop(row) {
			const dragId = this.dragId
			this.dragId = null
			if (!this.canManage || !dragId) return
			if (isClosedPlaceholder(row)) return
			const ids = dropAgendaItem(
				buildAgendaTree(this.orderableRows()),
				dragId,
				row.id,
			)
			if (ids) this.persistOrder(ids)
		},

		/**
		 * The formality label of a row: a formality, adopted without debate,
		 * or nothing.
		 *
		 * @param {object} item The agenda item
		 * @return {string}
		 * @spec openspec/specs/agenda-live-management/spec.md#requirement-req-afh-001-formalities-are-marked-and-adopted-together
		 */
		formalityLabel(item) {
			if (item.formalityOutcome === 'adopted-without-debate') {
				return this.t('decidiq', 'Adopted without debate')
			}
			return item.isFormality ? this.t('decidiq', 'Formality') : ''
		},

		/**
		 * Mark an item as a formality, or take the mark off, through the
		 * chair-only endpoint, then reload the rows.
		 *
		 * @param {object} row The agenda item row
		 * @param {boolean} isFormality Whether it is a formality
		 * @spec openspec/specs/agenda-live-management/spec.md#requirement-req-afh-001-formalities-are-marked-and-adopted-together
		 */
		async setFormality(row, isFormality) {
			this.reorderError = ''
			try {
				await acceptedOrThrow(
					await putJson(formalityUrl(this.objectId, row.id), {
						isFormality,
					}),
				)
				await this.refresh()
			} catch (e) {
				this.reorderError =
					e?.message
					|| this.t('decidiq', 'The formality mark was not saved.')
			}
		},

		/**
		 * Save the new order in one call to the existing reorder endpoint,
		 * which renumbers every item, then reload the rows.
		 *
		 * @param {Array<string>} ids Agenda item ids in the new order.
		 * @spec openspec/specs/agenda-management/spec.md#requirement-req-amp-002-a-chair-or-secretary-reorders-the-agenda-on-the-meeting-page
		 */
		async persistOrder(ids) {
			this.reorderError = ''
			try {
				await acceptedOrThrow(
					await putJson(
						`/apps/decidiq/api/agendas/${this.objectId}/reorder`,
						{
							ids,
						},
					),
				)
				await this.refresh()
			} catch (e) {
				this.reorderError =
					e?.message || this.t('decidiq', 'The new order was not saved.')
			}
		},

		/**
		 * @param {?object} row An agenda row.
		 * @return {boolean} Whether it is a proposal waiting for the chair.
		 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
		 */
		isProposed(row) {
			return isProposed(row)
		},

		/**
		 * @param {?object} row An agenda row.
		 * @return {number|string} The number it shows: a proposal's place in the list, never its stored 999.
		 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
		 */
		shownOrderNumber(row) {
			return shownOrderNumber(row)
		},

		/**
		 * A row opens the edit form for the chair, secretary or admin and the item page for everyone else.
		 *
		 * @param {object} row The agenda row.
		 * @spec openspec/specs/agenda-management/spec.md#requirement-req-amp-003-every-agenda-row-opens-its-item-page
		 */
		onRowClick(row) {
			if (isClosedPlaceholder(row)) return
			if (this.canManage) {
				this.openEdit(row)
				return
			}
			this.openItem(row)
		},

		/**
		 * "Add agenda item": the chair, secretary or admin gets the full form, a member the member dialog that adds
		 * through the guarded route.
		 *
		 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
		 */
		openAdd() {
			if (this.canManage) {
				this.openCreate()
				return
			}
			this.memberError = ''
			this.memberAddOpen = true
		},

		/**
		 * Add a member's item through `POST /api/agendas/{id}/items`, which checks the membership and the
		 * meeting's lifecycle and decides whether the item is proposed.
		 *
		 * @param {object} payload What the member dialog submitted.
		 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
		 */
		async submitMemberItem(payload) {
			this.memberAddOpen = false
			await this.memberRequest(
				() => postJson(`/apps/decidiq/api/agendas/${this.objectId}/items`, memberItemBody(payload)),
				this.t('decidiq', 'The agenda item could not be added.'),
			)
		},

		/**
		 * Withdraw the member's own item through the guarded route, which renumbers the rest.
		 *
		 * @param {object} row The agenda row.
		 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
		 */
		async withdrawItem(row) {
			await this.memberRequest(
				() => fetch(
					generateUrl(`/apps/decidiq/api/agendas/${this.objectId}/items/${row.id}`),
					{ method: 'DELETE', headers: readRequestHeaders() },
				),
				this.t('decidiq', 'The agenda item could not be withdrawn.'),
			)
		},

		/**
		 * The chair's two formality actions on a row: mark as formality, and discuss it after all.
		 *
		 * @return {Array<object>} The two row actions.
		 * @spec openspec/specs/relation-tab-ui/spec.md
		 */
		formalityActions() {
			return [
				{
					label: this.t('decidiq', 'Mark as formality'),
					icon: Gavel,
					visible: (row) => this.canManage && !row.formalityOutcome && !row.isFormality,
					handler: (row) => this.setFormality(row, true),
				},
				{
					label: this.t('decidiq', 'Discuss this item'),
					icon: Gavel,
					visible: (row) => this.canManage && !row.formalityOutcome && row.isFormality === true,
					handler: (row) => this.setFormality(row, false),
				},
			]
		},

		/**
		 * Send one guarded member request and refresh the agenda, or show the server's reason.
		 *
		 * @param {function(): Promise<Response>} send Starts the request and resolves to its response.
		 * @param {string} failure The message when the server gives none.
		 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
		 */
		async memberRequest(send, failure) {
			this.memberError = ''
			try {
				await acceptedOrThrow(await send())
				await this.refresh()
			} catch (e) {
				this.memberError = e?.message || failure
			}
		},

		/** @spec openspec/specs/relation-tab-ui/spec.md */
		async openCreate() {
			const store = ensureRelationType('agenda-item')
			if (!this.agendaSchema)
				this.agendaSchema = await store.fetchSchema('agenda-item')
			this.editTarget = null
			this.openForm()
		},

		/**
		 * @param row
		 * @spec openspec/specs/agenda-management/spec.md
		 */
		async openEdit(row) {
			if (isClosedPlaceholder(row)) return
			const store = ensureRelationType('agenda-item')
			if (!this.agendaSchema)
				this.agendaSchema = await store.fetchSchema('agenda-item')
			// Strip the presentation-only nesting indicator before editing.

			const { titleDisplay, ...item } = row
			this.editTarget = item
			this.openForm()
		},

		/**
		 * Open the form and follow the type picked in it, so the fields that
		 * type declares appear as soon as it is chosen.
		 *
		 * The dialog keeps its values internally and emits no change event, so
		 * its reactive `formData.type` is watched once it has mounted.
		 *
		 * @spec openspec/specs/questions-as-agenda-items/spec.md
		 */
		openForm() {
			this.formType = this.editTarget?.type || null
			this.formTypeFields = { ...(this.editTarget?.typeFields || {}) }
			this.formOpen = true
			this.$nextTick(() => {
				this.unwatchFormType?.()
				this.unwatchFormType = this.$watch(
					() => this.$refs.formDialog?.formData?.type,
					(value) => {
						if (value !== undefined) this.formType = value || null
					},
				)
			})
		},

		/** @spec openspec/specs/questions-as-agenda-items/spec.md */
		closeForm() {
			this.unwatchFormType?.()
			this.unwatchFormType = null
			this.formOpen = false
		},

		/**
		 * @param formData
		 * @spec openspec/specs/relation-tab-ui/spec.md
		 */
		async onConfirm(formData) {
			const missing = missingRequiredTypeFields(
				typeFieldInputs(this.formItemType),
				this.formTypeFields,
			)
			if (missing.length > 0) {
				this.$refs.formDialog?.setResult({
					error: this.t('decidiq', 'Fill in: {fields}', {
						fields: missing.join(', '),
					}),
				})
				return
			}
			const store = ensureRelationType('agenda-item')
			try {
				await saveOrThrow(store, 'agenda-item', {
					...formData,
					typeFields: this.formTypeFields,
					meeting: this.objectId,
				})
				this.$refs.formDialog?.setResult({ success: true })
				this.refresh()
			} catch (e) {
				this.$refs.formDialog?.setResult({
					error: e?.message || this.t('decidiq', 'Save failed.'),
				})
			}
		},

		/** @spec openspec/specs/relation-tab-ui/spec.md */
		async confirmDelete() {
			const store = ensureRelationType('agenda-item')
			try {
				await store.deleteObject('agenda-item', this.deleteTarget.id)
				this.$refs.deleteDialog?.setResult({ success: true })
				this.refresh()
			} catch (e) {
				this.$refs.deleteDialog?.setResult({
					error: e?.message || this.t('decidiq', 'Delete failed.'),
				})
			}
		},
	},
}
</script>

<style scoped src="./relationTab.css"></style>

<style scoped>
.decidiq-tab__header-actions {
	display: flex;
	gap: var(--default-grid-baseline);
	flex-wrap: wrap;
}

.decidiq-tab__annotation-badge {
	margin-inline-start: var(--default-grid-baseline);
	padding: 0 var(--default-grid-baseline);
	border-radius: var(--border-radius-pill);
	background: var(--color-primary-element-light);
	color: var(--color-primary-element-light-text, var(--color-main-text));
	font-size: var(--font-size-small, 13px);
	white-space: nowrap;
}

.decidiq-tab__proposed-badge {
	margin-inline-start: var(--default-grid-baseline);
	padding: 0 var(--default-grid-baseline);
	border-radius: var(--border-radius-pill);
	background: var(--color-warning);
	color: var(--color-warning-text, var(--color-main-text));
	font-size: var(--font-size-small, 13px);
	white-space: nowrap;
}

.decidiq-tab__order {
	display: inline-flex;
	align-items: center;
	gap: 2px;
}

.decidiq-tab__order--draggable {
	cursor: grab;
}

.decidiq-tab__drag-handle {
	color: var(--color-text-maxcontrast);
}

.decidiq-tab__statutory-list {
	margin: 0;
	padding-inline-start: calc(var(--default-grid-baseline) * 4);
	list-style: disc;
}
</style>
