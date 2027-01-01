<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
 Agenda builder: drag-and-drop ordering, proposals, spokespersons,
 recurring items, statutory ALV enforcement, and hierarchical sub-items.

 Sub-items (additive `parentItem` on AgendaItem) render nested under
 their parent; reordering keeps children grouped under their parent and
 persists the flattened parent→children order through the existing
 reorder endpoint. For `general_assembly` meetings a warning lists the
 missing statutory ALV items (BW 2:38).

 Dialogs live in src/dialogs/ per the modal-isolation rule (ADR-004).

 @spec openspec/specs/agenda-management/spec.md
-->
<template>
	<div
		class="agenda-builder"
		role="region"
		:aria-label="t('decidiq', 'Agenda builder')">
		<!-- Header with total duration -->
		<div class="agenda-builder__header">
			<h3 class="agenda-builder__title">
				{{ t('decidiq', 'Agenda builder') }}
			</h3>
			<span class="agenda-builder__duration" aria-live="polite">
				{{
					t('decidiq', 'Total duration: {min} min', {
						min: totalDuration,
					})
				}}
			</span>
			<div class="agenda-builder__actions">
				<NcButton
					v-if="canEdit && canShowRecurring"
					@click="showRecurringDialog = true">
					{{ t('decidiq', 'Add recurring items') }}
				</NcButton>
				<NcButton
					v-if="canAddItem || canChairAmend"
					data-testid="add-agenda-item"
					@click="showProposeDialog = true">
					{{ t('decidiq', 'Add agenda item') }}
				</NcButton>
			</div>
		</div>

		<!-- Members add items until the meeting opens (REQ-BLD-008) -->
		<NcNoteCard
			v-if="!canAddItem && !isChair"
			type="info"
			data-testid="agenda-closed">
			{{
				t(
					'decidiq',
					'The meeting has started; ask the chair to add the item',
				)
			}}
		</NcNoteCard>
		<NcNoteCard
			v-if="submitError"
			type="error"
			data-testid="add-agenda-item-error">
			{{ submitError }}
		</NcNoteCard>

		<!-- Statutory ALV items warning (BW 2:38) -->
		<NcNoteCard
			v-if="missingStatutory.length > 0"
			type="warning"
			data-testid="statutory-items-warning">
			<p>
				{{
					t(
						'decidiq',
						'This general assembly agenda is missing legally required items:',
					)
				}}
			</p>
			<ul class="agenda-builder__statutory-list">
				<li v-for="required in missingStatutory" :key="required.id">
					{{ t('decidiq', required.label) }}
				</li>
			</ul>
		</NcNoteCard>

		<!-- Proposal inbox (chair only) -->
		<div
			v-if="isChair && proposalItems.length > 0"
			class="agenda-builder__proposals">
			<h4>{{ t('decidiq', 'Proposed items') }}</h4>
			<ul class="agenda-builder__proposal-list" role="list">
				<li
					v-for="proposal in proposalItems"
					:key="proposal.id"
					class="agenda-builder__proposal-item"
					role="listitem">
					<span class="agenda-builder__proposal-title">{{
						proposal.title
					}}</span>
					<div class="agenda-builder__proposal-actions">
						<NcButton
							:aria-label="
								t('decidiq', 'Approve proposal {title}', {
									title: proposal.title,
								})
							"
							variant="success"
							@click="approveProposal(proposal)">
							{{ t('decidiq', 'Approve') }}
						</NcButton>
						<NcButton
							:aria-label="
								t('decidiq', 'Reject proposal {title}', {
									title: proposal.title,
								})
							"
							variant="error"
							@click="rejectTarget = proposal">
							{{ t('decidiq', 'Reject') }}
						</NcButton>
					</div>
				</li>
			</ul>
		</div>

		<!-- Drag-and-drop tree list: top-level items with nested sub-items -->
		<ol
			ref="itemList"
			class="agenda-builder__list"
			role="list"
			:aria-label="t('decidiq', 'Agenda items, drag to reorder')">
			<li
				v-for="(node, index) in agendaTree"
				:key="node.item.id"
				class="agenda-builder__item"
				:draggable="isChair"
				role="listitem"
				:aria-label="
					t('decidiq', 'Agenda item {n}: {title}', {
						n: node.item.orderNumber,
						title: node.item.title,
					})
				"
				@dragstart="isChair ? onDragStart($event, index) : null"
				@dragover.prevent="isChair ? onDragOver($event, index) : null"
				@drop="isChair ? onDrop($event, index) : null"
				@dragend="isChair ? onDragEnd() : null"
				@keydown.up.prevent="moveTopLevel(index, -1)"
				@keydown.down.prevent="moveTopLevel(index, 1)">
				<div class="agenda-builder__item-row">
					<span class="agenda-builder__item-order" aria-hidden="true">
						{{ node.item.orderNumber }}
					</span>

					<CnStatusBadge
						:label="itemTypeLabel(node.item.itemType)"
						:aria-label="
							t('decidiq', 'Type: {type}', {
								type: node.item.itemType,
							})
						" />

					<span class="agenda-builder__item-title">{{
						node.item.title
					}}</span>

					<span
						v-if="submitterOf(node.item)"
						class="agenda-builder__item-submitter"
						data-testid="agenda-item-submitter">
						{{
							t('decidiq', 'by {name}', {
								name: submitterOf(node.item),
							})
						}}
					</span>

					<span
						v-if="node.item.estimatedDuration"
						class="agenda-builder__item-duration">
						{{ node.item.estimatedDuration }} {{ t('decidiq', 'min') }}
					</span>

					<!-- Spokesperson -->
					<span
						v-if="getSpokesperson(node.item)"
						class="agenda-builder__item-spokesperson">
						<NcUserBubble
							:user="getSpokesperson(node.item)"
							:showUserStatus="false" />
					</span>

					<!-- Attachment count -->
					<span
						v-if="(node.item.files || []).length > 0"
						class="agenda-builder__item-attachments"
						:aria-label="
							n(
								'decidiq',
								'{n} attachment',
								'{n} attachments',
								(node.item.files || []).length,
								{
									n: (node.item.files || []).length,
								},
							)
						">
						📎 {{ (node.item.files || []).length }}
					</span>

					<!-- COI badge -->
					<span
						v-if="coiCount(node.item) > 0"
						class="agenda-builder__item-coi"
						:aria-label="
							n(
								'decidiq',
								'{n} conflict of interest declaration',
								'{n} conflict of interest declarations',
								coiCount(node.item),
								{
									n: coiCount(node.item),
								},
							)
						">
						{{ t('decidiq', 'COI ({n})', { n: coiCount(node.item) }) }}
					</span>

					<!-- Spokesperson assignment (chair/secretary only) -->
					<NcButton
						v-if="isChair"
						size="small"
						:aria-label="
							t('decidiq', 'Assign spokesperson for {title}', {
								title: node.item.title,
							})
						"
						@click="openSpokespersonDialog(node.item)">
						{{
							getSpokesperson(node.item)
								? t('decidiq', 'Change spokesperson')
								: t('decidiq', 'Assign spokesperson')
						}}
					</NcButton>

					<!-- Add sub-item (chair/secretary only) -->
					<NcButton
						v-if="isChair && !node.item.parentItem"
						size="small"
						data-testid="agenda-add-sub-item"
						:aria-label="
							t('decidiq', 'Add sub-item under {title}', {
								title: node.item.title,
							})
						"
						@click="openAddSubItemDialog(node.item)">
						{{ t('decidiq', 'Add sub-item') }}
					</NcButton>

					<!-- Remove (chair/secretary, meeting in session) -->
					<NcButton
						v-if="canChairAmend"
						size="small"
						data-testid="remove-agenda-item"
						:aria-label="
							t('decidiq', 'Remove {title}', {
								title: node.item.title,
							})
						"
						@click="removeTarget = node.item">
						{{ t('decidiq', 'Remove') }}
					</NcButton>

					<!-- Move buttons (keyboard accessible) -->
					<NcButton
						v-if="isChair"
						size="small"
						:disabled="index === 0"
						:aria-label="
							t('decidiq', 'Move {title} up', {
								title: node.item.title,
							})
						"
						@click="moveTopLevel(index, -1)">
						↑
					</NcButton>
					<NcButton
						v-if="isChair"
						size="small"
						:disabled="index === agendaTree.length - 1"
						:aria-label="
							t('decidiq', 'Move {title} down', {
								title: node.item.title,
							})
						"
						@click="moveTopLevel(index, 1)">
						↓
					</NcButton>
				</div>

				<!-- Nested sub-items -->
				<ol
					v-if="node.children.length > 0"
					class="agenda-builder__sublist"
					role="list"
					:aria-label="
						t('decidiq', 'Sub-items of {title}', {
							title: node.item.title,
						})
					">
					<li
						v-for="(child, childIndex) in node.children"
						:key="child.id"
						class="agenda-builder__subitem"
						data-testid="agenda-sub-item"
						role="listitem"
						:aria-label="
							t('decidiq', 'Sub-item: {title}', {
								title: child.title,
							})
						"
						@keydown.up.prevent="moveChild(index, childIndex, -1)"
						@keydown.down.prevent="moveChild(index, childIndex, 1)">
						<span
							class="agenda-builder__subitem-marker"
							aria-hidden="true"
							>↳</span
						>

						<CnStatusBadge
							:label="itemTypeLabel(child.itemType)"
							:aria-label="
								t('decidiq', 'Type: {type}', {
									type: child.itemType,
								})
							" />

						<span class="agenda-builder__item-title">{{
							child.title
						}}</span>

						<span
							v-if="child.estimatedDuration"
							class="agenda-builder__item-duration">
							{{ child.estimatedDuration }} {{ t('decidiq', 'min') }}
						</span>

						<span
							v-if="getSpokesperson(child)"
							class="agenda-builder__item-spokesperson">
							<NcUserBubble
								:user="getSpokesperson(child)"
								:showUserStatus="false" />
						</span>

						<NcButton
							v-if="isChair"
							size="small"
							:aria-label="
								t('decidiq', 'Assign spokesperson for {title}', {
									title: child.title,
								})
							"
							@click="openSpokespersonDialog(child)">
							{{
								getSpokesperson(child)
									? t('decidiq', 'Change spokesperson')
									: t('decidiq', 'Assign spokesperson')
							}}
						</NcButton>

						<NcButton
							v-if="canChairAmend"
							size="small"
							data-testid="remove-agenda-item"
							:aria-label="
								t('decidiq', 'Remove {title}', {
									title: child.title,
								})
							"
							@click="removeTarget = child">
							{{ t('decidiq', 'Remove') }}
						</NcButton>
						<NcButton
							v-if="isChair"
							size="small"
							:disabled="childIndex === 0"
							:aria-label="
								t('decidiq', 'Move {title} up', {
									title: child.title,
								})
							"
							@click="moveChild(index, childIndex, -1)">
							↑
						</NcButton>
						<NcButton
							v-if="isChair"
							size="small"
							:disabled="childIndex === node.children.length - 1"
							:aria-label="
								t('decidiq', 'Move {title} down', {
									title: child.title,
								})
							"
							@click="moveChild(index, childIndex, 1)">
							↓
						</NcButton>
					</li>
				</ol>
			</li>
		</ol>

		<!-- Recurring items dialog -->
		<RecurringItemsDialog
			v-if="showRecurringDialog"
			:recurringItems="recurringItems"
			@add="addSelectedRecurring"
			@close="showRecurringDialog = false" />

		<!-- Propose item dialog -->
		<ProposeAgendaItemDialog
			v-if="showProposeDialog"
			:direct="canChairAmend"
			:nextNumber="agendaTree.length + 1"
			@submit="submitProposal"
			@close="showProposeDialog = false" />

		<!-- The chair says why a proposal is rejected -->
		<RejectProposalDialog
			v-if="rejectTarget"
			:title="rejectTarget.title"
			@submit="confirmReject"
			@close="rejectTarget = null" />

		<!-- The chair removes an item of the meeting in session, after confirming -->
		<CnDeleteDialog
			v-if="removeTarget"
			ref="removeDialog"
			:item="removeTarget"
			nameField="title"
			:dialogTitle="t('decidiq', 'Remove item?')"
			:eyebrow="removeEyebrow"
			:description="removeDescription"
			:confirmLabel="t('decidiq', 'Remove')"
			@confirm="confirmRemove"
			@close="removeTarget = null" />

		<!-- Spokesperson selector dialog -->
		<SpokespersonDialog
			v-if="spokespersonDialog.open"
			:participants="participants"
			:hasSpokesperson="!!getSpokesperson(spokespersonDialog.item)"
			@assign="assignSpokesperson(spokespersonDialog.item, $event)"
			@remove="removeSpokesperson(spokespersonDialog.item)"
			@close="spokespersonDialog.open = false" />

		<!-- Add sub-item dialog -->
		<AddSubItemDialog
			v-if="addSubItemDialog.open"
			:parentTitle="
				addSubItemDialog.parent ? addSubItemDialog.parent.title : ''
			"
			@submit="createSubItem"
			@close="addSubItemDialog.open = false" />
	</div>
</template>

<script>
import { CnDeleteDialog, CnStatusBadge } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { NcButton, NcNoteCard, NcUserBubble } from '@nextcloud/vue'
import AddSubItemDialog from '../dialogs/AddSubItemDialog.vue'
import ProposeAgendaItemDialog from '../dialogs/ProposeAgendaItemDialog.vue'
import RecurringItemsDialog from '../dialogs/RecurringItemsDialog.vue'
import RejectProposalDialog from '../dialogs/RejectProposalDialog.vue'
import SpokespersonDialog from '../dialogs/SpokespersonDialog.vue'
import {
	buildAgendaTree,
	flattenTree,
	missingStatutoryItems,
} from '../services/agendaRules.js'
import { fetchRecurringAgendaItems } from '../services/recurringAgendaItems.js'
import { useObjectStore } from '../store/store.js'
import { saveOrThrow } from '../utils/saveOrThrow.js'
import { itemTypeLabel } from '../utils/statusLabels.js'

/**
 * The body of an agenda add: title and description, plus the type and duration when the chair's dialog gave them.
 *
 * @param {object} payload What the add dialog submitted.
 * @return {object} The request body.
 * @spec openspec/changes/live-agenda-chair-rights/specs/agenda-live-management/spec.md#requirement-req-liv-001-chair-can-amend-the-agenda-during-an-open-meeting
 */
function proposalBody(payload) {
	const body = { title: payload.title, description: payload.description }
	if (payload.itemType) {
		body.itemType = payload.itemType
	}
	if (payload.estimatedDuration) {
		body.estimatedDuration = payload.estimatedDuration
	}
	return body
}

/**
 * Whether an item waits off the agenda: a proposal, or a rejected one.
 *
 * @param {object} item The agenda item
 * @return {boolean}
 */
function isOffAgenda(item) {
	return item.status === 'proposed' || item.status === 'rejected'
}

/**
 * @spec openspec/specs/agenda-management/spec.md
 */
export default {
	name: 'AgendaBuilder',

	components: {
		AddSubItemDialog,
		CnDeleteDialog,
		CnStatusBadge,
		NcButton,
		NcNoteCard,
		NcUserBubble,
		ProposeAgendaItemDialog,
		RecurringItemsDialog,
		RejectProposalDialog,
		SpokespersonDialog,
	},

	props: {
		/** UUID of the meeting whose agenda is being built */
		meetingId: { type: String, required: true },
		/** Whether to show edit controls (chair/secretary) */
		isChair: { type: Boolean, default: false },
		/**
		 * The meeting's governance body. Sent with the items the builder creates, so the
		 * register lets the body's chair and secretary create them (REQ-BLD-008).
		 */
		governanceBody: { type: String, default: '' },
		/** Meeting lifecycle (scheduled/opened/paused/etc.) */
		lifecycle: { type: String, default: 'scheduled' },
		/** Meeting type — `general_assembly` activates statutory ALV enforcement */
		meetingType: { type: String, default: '' },
		/** Agenda items for this meeting */
		items: { type: Array, default: () => [] },
		/** Participants for spokesperson assignment */
		participants: { type: Array, default: () => [] },
	},

	emits: ['reordered', 'itemUpdated'],

	/** @spec exclude setup() only wires the shared object store ref; no domain logic */
	setup() {
		const objectStore = useObjectStore()
		return { objectStore }
	},

	data() {
		return {
			/** Items in current sort order (mutable copy) */
			localItems: [],
			/** Index of the top-level node being dragged */
			dragIndex: null,
			showRecurringDialog: false,
			showProposeDialog: false,
			removeTarget: null,
			rejectTarget: null,
			submitError: '',
			recurringItems: [],
			spokespersonDialog: { open: false, item: null },
			addSubItemDialog: { open: false, parent: null },
		}
	},

	computed: {
		/**
		 * The eyebrow of the remove dialog: the item's place on the agenda, as on board DcLiveMeeting.
		 *
		 * @return {string} "Agenda item 4", or empty when the item has no order number.
		 * @spec openspec/changes/live-agenda-chair-rights/specs/agenda-live-management/spec.md#requirement-req-liv-001-chair-can-amend-the-agenda-during-an-open-meeting
		 */
		/**
		 * The note of the remove dialog: who submitted the item, when that is a participant, and that the rest is renumbered.
		 *
		 * @return {string}
		 * @spec openspec/changes/live-agenda-chair-rights/specs/agenda-live-management/spec.md#requirement-req-liv-001-chair-can-amend-the-agenda-during-an-open-meeting
		 */
		removeDescription() {
			const name = this.submitterOf(this.removeTarget)
			return name
				? this.t(
						'decidiq',
						'The item was submitted by {name}. The other items are renumbered.',
						{ name },
					)
				: this.t('decidiq', 'The other items are renumbered.')
		},

		removeEyebrow() {
			const n = this.removeTarget?.orderNumber
			return n ? this.t('decidiq', 'Agenda item {n}', { n }) : ''
		},

		/** @spec openspec/specs/agenda-management/spec.md */
		agendaTree() {
			return buildAgendaTree(this.localItems.filter((i) => !isOffAgenda(i)))
		},

		/** @spec openspec/specs/agenda-management/spec.md */
		missingStatutory() {
			return missingStatutoryItems(this.meetingType, this.localItems)
		},

		/** @spec openspec/specs/agenda-management/spec.md */
		totalDuration() {
			return this.localItems.reduce((sum, item) => {
				const d = item.estimatedDuration
				return sum + (d != null ? d : 0)
			}, 0)
		},

		/** @spec openspec/specs/agenda-management/spec.md */
		proposalItems() {
			return this.localItems.filter((i) => i.status === 'proposed')
		},

		/** @spec openspec/specs/agenda-management/spec.md */
		canEdit() {
			return ['scheduled', 'opened'].includes(this.lifecycle)
		},

		/**
		 * Members add items while the meeting is draft or scheduled; adding closes when it opens.
		 *
		 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
		 */
		canAddItem() {
			return ['draft', 'scheduled'].includes(this.lifecycle)
		},

		/**
		 * The chair adds and removes items of a meeting in session; the server checks the role too.
		 *
		 * @spec openspec/changes/live-agenda-chair-rights/specs/agenda-live-management/spec.md#requirement-req-liv-001-chair-can-amend-the-agenda-during-an-open-meeting
		 */
		canChairAmend() {
			return this.isChair && this.lifecycle === 'opened'
		},

		/** @spec openspec/specs/agenda-management/spec.md */
		canShowRecurring() {
			return true
		},
	},

	watch: {
		items: {
			immediate: true,
			deep: true,
			/**
			 * @param val
			 * @spec openspec/specs/agenda-management/spec.md
			 */
			handler(val) {
				this.localItems = val ? val.slice() : []
			},
		},
	},

	/** @spec exclude lifecycle hook; body only calls the already-spec'd loadRecurringItems() */
	created() {
		this.loadRecurringItems()
	},

	methods: {
		itemTypeLabel,
		// -----------------------------------------------------------------------
		// Drag-and-drop helpers (top-level nodes; children follow their parent)
		// -----------------------------------------------------------------------

		/**
		 * @param event
		 * @param index
		 * @spec openspec/specs/agenda-management/spec.md
		 */
		onDragStart(event, index) {
			this.dragIndex = index
			if (event.dataTransfer) {
				event.dataTransfer.effectAllowed = 'move'
			}
		},

		/**
		 * @param event
		 * @param index
		 * @spec openspec/specs/agenda-management/spec.md
		 */
		onDragOver(event, index) {
			if (this.dragIndex === null || this.dragIndex === index) return
			event.preventDefault()
		},

		/**
		 * @param event
		 * @param targetIndex
		 * @spec openspec/specs/agenda-management/spec.md
		 */
		onDrop(event, targetIndex) {
			if (this.dragIndex === null || this.dragIndex === targetIndex) return
			const tree = this.agendaTree.slice()
			const [moved] = tree.splice(this.dragIndex, 1)
			tree.splice(targetIndex, 0, moved)
			this.dragIndex = null
			this.applyTreeOrder(tree)
		},

		/** @spec openspec/specs/agenda-management/spec.md */
		onDragEnd() {
			this.dragIndex = null
		},

		/**
		 * @param index
		 * @param delta
		 * @spec openspec/specs/agenda-management/spec.md
		 */
		moveTopLevel(index, delta) {
			const target = index + delta
			if (target < 0 || target >= this.agendaTree.length) return
			const tree = this.agendaTree.slice()
			;[tree[index], tree[target]] = [tree[target], tree[index]]
			this.applyTreeOrder(tree)
		},

		/**
		 * @param parentIndex
		 * @param childIndex
		 * @param delta
		 * @spec openspec/specs/agenda-management/spec.md
		 */
		moveChild(parentIndex, childIndex, delta) {
			const target = childIndex + delta
			const tree = this.agendaTree.map((node) => ({
				item: node.item,
				children: node.children.slice(),
			}))
			const siblings = tree[parentIndex]?.children
			if (!siblings || target < 0 || target >= siblings.length) return
			;[siblings[childIndex], siblings[target]] = [
				siblings[target],
				siblings[childIndex],
			]
			this.applyTreeOrder(tree)
		},

		/**
		 * Flatten the tree parent→children, renumber globally, and persist.
		 *
		 * @param {Array<object>} tree Reordered agenda tree.
		 * @spec openspec/specs/agenda-management/spec.md
		 */
		applyTreeOrder(tree) {
			const flat = flattenTree(tree)
			flat.forEach((item, i) => {
				item.orderNumber = i + 1
			})
			this.localItems = flat.concat(this.proposalItems)
			this.persistReorder(flat.map((i) => i.id))
		},

		/**
		 * @param ids
		 * @spec openspec/specs/agenda-management/spec.md
		 */
		async persistReorder(ids) {
			try {
				const response = await fetch(
					OC.generateUrl(
						`/apps/decidiq/api/agendas/${this.meetingId}/reorder`,
					),
					{
						method: 'PUT',
						headers: {
							'Content-Type': 'application/json',
							requesttoken: OC.requestToken,
						},
						body: JSON.stringify({ ids }),
					},
				)
				if (!response.ok) {
					console.error(
						'Failed to persist agenda reorder:',
						response.status,
					)
					return
				}
				this.$emit('reordered', ids)
			} catch (e) {
				console.error('Failed to persist agenda reorder:', e)
			}
		},

		// -----------------------------------------------------------------------
		// Sub-items
		// -----------------------------------------------------------------------

		/**
		 * @param parent
		 * @spec openspec/specs/agenda-management/spec.md
		 */
		openAddSubItemDialog(parent) {
			this.addSubItemDialog = { open: true, parent }
		},

		/**
		 * @param payload
		 * @spec openspec/specs/agenda-management/spec.md
		 */
		async createSubItem(payload) {
			const parent = this.addSubItemDialog.parent
			if (!parent) return
			const maxOrder = this.localItems.reduce(
				(max, i) => Math.max(max, i.orderNumber ?? 0),
				0,
			)
			try {
				await saveOrThrow(this.objectStore, 'agenda-item', {
					title: payload.title,
					itemType: payload.itemType,
					estimatedDuration: payload.estimatedDuration,
					parentItem: parent.id,
					orderNumber: maxOrder + 1,
					...this.meetingFields(),
				})
				this.$emit('itemUpdated', null)
			} catch (e) {
				console.error('Failed to create sub-item:', e)
			} finally {
				this.addSubItemDialog = { open: false, parent: null }
			}
		},

		// -----------------------------------------------------------------------
		// Spokesperson
		// -----------------------------------------------------------------------

		/**
		 * The display name of the participant who submitted an item, as on board DcLiveMeeting ("Decision · Marleen").
		 *
		 * @param {object|null} item The agenda item.
		 * @return {string} The name, or empty when the owner is not a participant of the body.
		 * @spec openspec/changes/live-agenda-chair-rights/specs/agenda-live-management/spec.md#requirement-req-liv-001-chair-can-amend-the-agenda-during-an-open-meeting
		 */
		submitterOf(item) {
			const owner = item?.['@self']?.owner ?? item?.owner
			if (!owner) {
				return ''
			}
			const participant = this.participants.find(
				(p) => p?.nextcloudUserId === owner,
			)
			return participant?.displayName ?? ''
		},

		/**
		 * @param item
		 * @spec openspec/specs/agenda-management/spec.md
		 */
		getSpokesperson(item) {
			return item?.relations?.spokesperson?.[0]?.owner ?? null
		},

		/**
		 * @param item
		 * @spec openspec/specs/agenda-management/spec.md
		 */
		openSpokespersonDialog(item) {
			this.spokespersonDialog = { open: true, item }
		},

		/**
		 * @param item
		 * @param participant
		 * @spec openspec/specs/agenda-management/spec.md
		 */
		async assignSpokesperson(item, participant) {
			try {
				await saveOrThrow(this.objectStore, 'agenda-item', {
					...item,
					relations: {
						...(item.relations ?? {}),
						spokesperson: [{ id: participant.id }],
					},
				})
				this.$emit('itemUpdated', item.id)
			} catch (e) {
				console.error('Failed to assign spokesperson:', e)
			} finally {
				this.spokespersonDialog.open = false
			}
		},

		/**
		 * @param item
		 * @spec openspec/specs/agenda-management/spec.md
		 */
		async removeSpokesperson(item) {
			try {
				const relations = { ...(item.relations ?? {}) }
				delete relations.spokesperson
				await saveOrThrow(this.objectStore, 'agenda-item', {
					...item,
					relations,
				})
				this.$emit('itemUpdated', item.id)
			} catch (e) {
				console.error('Failed to remove spokesperson:', e)
			} finally {
				this.spokespersonDialog.open = false
			}
		},

		// -----------------------------------------------------------------------
		// COI badge
		// -----------------------------------------------------------------------

		/**
		 * @param item
		 * @spec openspec/specs/agenda-management/spec.md
		 */
		coiCount(item) {
			const notes = item?.notes ?? []
			return notes.filter((n) => (n.title ?? '').startsWith('COI:')).length
		},

		// -----------------------------------------------------------------------
		// Recurring items
		// -----------------------------------------------------------------------

		/**
		 * Load the reusable "recurring" agenda-item templates for the
		 * Add-recurring-items dialog.
		 *
		 * ⚠️ DO NOT PUT THIS BACK ON `objectStore.fetchCollection()`.
		 * The shared object store keeps exactly ONE collection slot per type
		 * (`this.collections = { ...this.collections, [type]: results }` in
		 * `useObjectStore.fetchCollection`), so any differently-filtered fetch of
		 * the same type OVERWRITES the previous one. This component is mounted by
		 * LiveMeeting only for the chair, and its `created()` hook fired
		 * `agenda-item?isRecurring=true` right after LiveMeeting's own
		 * `agenda-item?meeting=<id>` — the recurring response landed last and
		 * replaced the meeting's agenda in the cache with templates belonging to
		 * other meetings. `LiveMeeting.allItems` then filtered them all away, so
		 * the CHAIR saw an empty agenda and an empty "Activate item" list while a
		 * non-chair (who never mounts this component) saw the agenda correctly.
		 *
		 * Measured on the dev instance, 2026-08-16: `agenda-item?meeting=<id>`
		 * returned `total: 1`, `agenda-item?isRecurring=true` returned `total: 2`,
		 * and `.live-meeting__activate-list` rendered as an empty `<ul>`.
		 *
		 * This is a read whose result is component-local (`recurringItems` feeds
		 * one dialog), so it must not touch the shared cache at all.
		 *
		 * @spec openspec/specs/agenda-management/spec.md
		 */
		async loadRecurringItems() {
			try {
				this.recurringItems = await fetchRecurringAgendaItems()
			} catch (e) {
				console.error('Failed to load recurring items:', e)
			}
		},

		/**
		 * @param selectedIds
		 * @spec openspec/specs/agenda-management/spec.md
		 */
		async addSelectedRecurring(selectedIds) {
			let order = this.localItems.length + 1

			for (const srcId of selectedIds) {
				const src = this.recurringItems.find((r) => r.id === srcId)
				if (!src) continue

				try {
					await saveOrThrow(this.objectStore, 'agenda-item', {
						title: src.title,
						itemType: src.itemType,
						estimatedDuration: src.estimatedDuration,
						isRecurring: true,
						orderNumber: order,
						...this.meetingFields(),
					})
					order++
				} catch (e) {
					console.error('Failed to add recurring item:', e)
				}
			}

			this.showRecurringDialog = false
			this.$emit('itemUpdated', null)
		},

		// -----------------------------------------------------------------------
		// Proposal inbox (chair)
		// -----------------------------------------------------------------------

		/**
		 * Accept a proposal: the guarded route puts it after the last agenda item.
		 *
		 * @param {object} item The proposed agenda item
		 * @return {Promise<void>}
		 * @spec openspec/changes/live-agenda-chair-rights/specs/agenda-live-management/spec.md#requirement-req-liv-005-the-chairs-agenda-rights-come-from-the-body-role-not-from-ownership-or-admin
		 */
		async approveProposal(item) {
			await this.decideProposal(item, 'accept', '')
		},

		/**
		 * Reject a proposal: the guarded route marks it rejected and tells the proposer.
		 *
		 * @param {object} item The proposed agenda item
		 * @param {string} reason Why it is rejected
		 * @return {Promise<void>}
		 * @spec openspec/changes/live-agenda-chair-rights/specs/agenda-live-management/spec.md#requirement-req-liv-005-the-chairs-agenda-rights-come-from-the-body-role-not-from-ownership-or-admin
		 */
		async rejectProposal(item, reason = '') {
			await this.decideProposal(item, 'reject', reason)
		},

		/**
		 * Reject the proposal the chair picked, with the reason given.
		 *
		 * @param {string} reason Why it is rejected
		 * @return {Promise<void>}
		 * @spec openspec/changes/live-agenda-chair-rights/specs/agenda-live-management/spec.md#requirement-req-liv-005-the-chairs-agenda-rights-come-from-the-body-role-not-from-ownership-or-admin
		 */
		async confirmReject(reason) {
			const item = this.rejectTarget
			this.rejectTarget = null
			await this.rejectProposal(item, reason.trim())
		},

		/**
		 * Send the chair's decision on a proposal to the guarded route, which checks
		 * the chair server-side; a refusal leaves the inbox as it was.
		 *
		 * @param {object} item The proposed agenda item
		 * @param {string} decision accept or reject
		 * @param {string} reason Why it is rejected
		 * @return {Promise<void>}
		 * @spec openspec/changes/live-agenda-chair-rights/specs/agenda-live-management/spec.md#requirement-req-liv-005-the-chairs-agenda-rights-come-from-the-body-role-not-from-ownership-or-admin
		 */
		async decideProposal(item, decision, reason) {
			try {
				const response = await fetch(
					OC.generateUrl(
						`/apps/decidiq/api/agendas/${this.meetingId}/items/${item.id}/proposal`,
					),
					{
						method: 'PUT',
						headers: {
							'Content-Type': 'application/json',
							requesttoken: OC.requestToken,
						},
						body: JSON.stringify({ decision, reason }),
					},
				)
				if (!response.ok) {
					console.error('Failed to decide the proposal:', response.status)
					return
				}
				this.$emit('itemUpdated', item.id)
			} catch (e) {
				console.error('Failed to decide the proposal:', e)
			}
		},

		// -----------------------------------------------------------------------
		// Submit proposal (all participants)
		// -----------------------------------------------------------------------

		/**
		 * The body field for an item the builder creates; none when the meeting names no body.
		 *
		 * @return {object}
		 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
		 */
		bodyFields() {
			return this.governanceBody ? { governanceBody: this.governanceBody } : {}
		},

		/**
		 * The meeting link, body field and meeting relation every item the builder creates carries.
		 *
		 * @return {object}
		 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
		 */
		meetingFields() {
			return {
				meeting: this.meetingId,
				...this.bodyFields(),
				relations: { meeting: [{ id: this.meetingId }] },
			}
		},

		/**
		 * @param payload
		 * @spec openspec/specs/agenda-management/spec.md
		 */
		async submitProposal(payload) {
			this.submitError = ''
			try {
				await axios.post(
					OC.generateUrl(
						`/apps/decidiq/api/agendas/${this.meetingId}/items`,
					),
					proposalBody(payload),
				)
				this.$emit('itemUpdated', null)
			} catch (e) {
				console.error('Failed to add agenda item:', e)
				this.submitError = this.refusalOf(e)
			}
			this.showProposeDialog = false
		},

		/**
		 * The guarded route of one item of this meeting.
		 *
		 * @param {object} item The agenda item
		 * @return {string}
		 * @spec openspec/changes/live-agenda-chair-rights/specs/agenda-live-management/spec.md#requirement-req-liv-001-chair-can-amend-the-agenda-during-an-open-meeting
		 */
		itemUrl(item) {
			return OC.generateUrl(
				`/apps/decidiq/api/agendas/${this.meetingId}/items/${item.id}`,
			)
		},

		/**
		 * Remove the confirmed item through the guarded route, which renumbers the rest.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/live-agenda-chair-rights/specs/agenda-live-management/spec.md#requirement-req-liv-001-chair-can-amend-the-agenda-during-an-open-meeting
		 */
		async confirmRemove() {
			const item = this.removeTarget
			try {
				await axios.delete(this.itemUrl(item))
				this.$refs.removeDialog?.setResult({ success: true })
				this.$emit('itemUpdated', item.id)
			} catch (e) {
				this.$refs.removeDialog?.setResult({
					error: this.refusalOf(
						e,
						this.t('decidiq', 'The agenda item could not be removed.'),
					),
				})
			}
		},

		/**
		 * The message the route refused with, or a generic one when it gave none.
		 *
		 * @param {Error} error The failed request.
		 * @param {string} fallback The message when the route gave none; the add message by default.
		 * @return {string}
		 * @spec openspec/changes/members-add-agenda-items/specs/agenda-builder/spec.md#requirement-req-bld-008-members-add-agenda-items-until-the-meeting-opens
		 */
		refusalOf(error, fallback = '') {
			return (
				error?.response?.data?.message
				|| fallback
				|| this.t('decidiq', 'The agenda item could not be added.')
			)
		},
	},
}
</script>

<style scoped>
.agenda-builder {
	display: flex;
	flex-direction: column;
	gap: var(--default-grid-baseline);
}

.agenda-builder__header {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: var(--default-grid-baseline);
	flex-wrap: wrap;
}

.agenda-builder__title {
	margin: 0;
	font-size: var(--default-font-size);
	font-weight: 700;
}

.agenda-builder__duration {
	color: var(--color-text-maxcontrast);
	font-size: var(--default-font-size);
}

.agenda-builder__actions {
	display: flex;
	gap: var(--default-grid-baseline);
}

.agenda-builder__statutory-list {
	margin: 0;
	padding-inline-start: calc(var(--default-grid-baseline) * 4);
	list-style: disc;
}

.agenda-builder__proposals {
	border: 1px solid var(--color-border-dark);
	border-radius: var(--border-radius);
	padding: var(--default-grid-baseline);
	background: var(--color-background-hover);
}

.agenda-builder__list {
	list-style: none;
	margin: 0;
	padding: 0;
}

.agenda-builder__item {
	display: flex;
	flex-direction: column;
	padding: var(--default-grid-baseline) 0;
	border-bottom: 1px solid var(--color-border);
	cursor: grab;
}

.agenda-builder__item:last-child {
	border-bottom: none;
}

.agenda-builder__item:focus-within {
	outline: 2px solid var(--color-primary-element);
	border-radius: var(--border-radius);
}

.agenda-builder__item-row {
	display: flex;
	align-items: center;
	gap: calc(var(--default-grid-baseline) * 2);
}

.agenda-builder__sublist {
	list-style: none;
	margin: 0;
	padding-inline-start: calc(var(--default-grid-baseline) * 8);
}

.agenda-builder__subitem {
	display: flex;
	align-items: center;
	gap: calc(var(--default-grid-baseline) * 2);
	padding: var(--default-grid-baseline) 0;
	border-top: 1px dashed var(--color-border);
}

.agenda-builder__subitem-marker {
	color: var(--color-text-maxcontrast);
	font-weight: 700;
}

.agenda-builder__item-order {
	min-width: 2rem;
	font-weight: 700;
	color: var(--color-text-maxcontrast);
	text-align: right;
}

.agenda-builder__item-title {
	flex: 1;
}

.agenda-builder__item-duration {
	color: var(--color-text-maxcontrast);
	font-size: calc(var(--default-font-size) * 0.875);
}

.agenda-builder__item-submitter {
	color: var(--color-text-maxcontrast);
	font-size: calc(var(--default-font-size) * 0.875);
}

.agenda-builder__item-coi {
	background: var(--color-error);
	color: var(--color-primary-element-text);
	border-radius: var(--border-radius-pill);
	padding: 0 var(--default-grid-baseline);
	font-size: calc(var(--default-font-size) * 0.75);
}

.agenda-builder__item-attachments {
	color: var(--color-text-maxcontrast);
	font-size: calc(var(--default-font-size) * 0.875);
}

.agenda-builder__proposal-list {
	list-style: none;
	margin: 0;
	padding: 0;
}

.agenda-builder__proposal-item {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: var(--default-grid-baseline);
	padding: var(--default-grid-baseline) 0;
	border-bottom: 1px solid var(--color-border);
}

.agenda-builder__proposal-item:last-child {
	border-bottom: none;
}

.agenda-builder__proposal-actions {
	display: flex;
	gap: var(--default-grid-baseline);
}
</style>
