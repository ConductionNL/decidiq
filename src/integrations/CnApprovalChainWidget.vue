<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
 CnApprovalChainWidget — the current step of the sign-off route travelling a
 host object, for the `decidiq-approval-chain` integration leaf (ADR-019 /
 ADR-066).

 It shows one thing well: which step the route is on, who it is waiting on,
 when it is due, and whether that date has passed. For the person whose turn it
 actually is, and only for them, it draws approve and reject.

 A REJECTION NEEDS A REASON. Not as politeness: the next person to open the
 document has to know what to change, and "rejected" on its own sends them back
 to whoever rejected it to ask. The button stays disabled until there is one.

 THE BUTTONS ARE A COURTESY, NOT THE GUARD. Whether they are drawn is decided
 here; whether the action is allowed is decided by decidiq's controller, which
 refuses an action by anybody the live step does not name. Someone who forges
 the request gets the same refusal as someone who never saw a button.

 It invokes nothing in the consuming app (ADR-066 decision 2): every write goes
 to decidiq's own controller.
-->
<template>
	<CnDetailCard
		v-if="!summarised"
		:title="cardTitle"
		:icon="cardIcon"
		:collapsible="collapsible">
		<NcLoadingIcon v-if="loading" :size="24" />

		<div v-else-if="error" class="cn-approval-chain__error" role="alert">
			{{ error }}
		</div>

		<div v-else-if="stages.length === 0" class="cn-approval-chain__empty">
			<p class="cn-approval-chain__empty-text">
				{{ emptyLabel }}
			</p>
			<form class="cn-approval-chain__start" @submit.prevent="startReview">
				<NcTextField
					v-model="startPeople"
					:label="peopleLabel"
					:helperText="peopleHelp"
					data-testid="cn-approval-chain-people" />
				<NcDateTimePickerNative
					id="cn-approval-chain-deadline"
					v-model="startDeadline"
					type="date"
					:label="deadlineLabel" />
				<NcSelect
					v-model="startSubstitute"
					:options="substituteOptions"
					:inputLabel="substituteLabel"
					:clearable="false"
					label="label"
					data-testid="cn-approval-chain-substitute" />
				<p v-if="substituteNeedsDeadline" class="cn-approval-chain__hint">
					{{ substituteDeadlineHint }}
				</p>
				<NcButton
					type="submit"
					variant="primary"
					:disabled="
						busy || startActors.length === 0 || substituteNeedsDeadline
					"
					data-testid="cn-approval-chain-start">
					{{ startLabel }}
				</NcButton>
			</form>
		</div>

		<div v-else-if="!current" class="cn-approval-chain__done">
			{{ concludedLabel }}
		</div>

		<template v-else>
			<div class="cn-approval-chain__step">
				<span class="cn-approval-chain__step-number">
					{{ stepLabel }}
				</span>
				<CnStatusBadge
					size="small"
					:variant="overdue ? 'error' : 'info'"
					:label="overdue ? overdueLabel : dueLabel" />
			</div>

			<p class="cn-approval-chain__actor">
				{{ waitingOnLabel }}
			</p>

			<div v-if="mayAct" class="cn-approval-chain__actions">
				<NcSelect
					v-if="templateOptions.length"
					v-model="reasonTemplate"
					:options="templateOptions"
					:inputLabel="templateLabel"
					label="name"
					trackBy="id"
					data-testid="cn-approval-chain-reason-template"
					@update:modelValue="useTemplate" />
				<NcTextField
					v-model="reason"
					:label="reasonLabel"
					:placeholder="reasonLabel"
					class="cn-approval-chain__reason" />
				<NcButton
					variant="primary"
					:disabled="busy"
					data-testid="cn-approval-chain-approve"
					@click="act('approved')">
					<template #icon>
						<Check :size="18" />
					</template>
					{{ approveLabel }}
				</NcButton>
				<NcButton
					variant="error"
					:disabled="busy || reason.trim() === ''"
					data-testid="cn-approval-chain-reject"
					@click="act('rejected')">
					<template #icon>
						<Close :size="18" />
					</template>
					{{ rejectLabel }}
				</NcButton>
			</div>

			<div
				v-else-if="mayActForAssignee"
				class="cn-approval-chain__actions cn-approval-chain__on-behalf">
				<p class="cn-approval-chain__actor">
					{{ onBehalfLabel }}
				</p>
				<NcSelect
					v-model="mandate"
					:options="mandates"
					:inputLabel="mandateLabel"
					:getOptionLabel="mandateOptionLabel"
					data-testid="cn-approval-chain-mandate" />
				<NcSelect
					v-if="templateOptions.length"
					v-model="reasonTemplate"
					:options="templateOptions"
					:inputLabel="templateLabel"
					label="name"
					trackBy="id"
					data-testid="cn-approval-chain-reason-template"
					@update:modelValue="useTemplate" />
				<NcTextField
					v-model="reason"
					:label="reasonLabel"
					:placeholder="reasonLabel"
					class="cn-approval-chain__reason" />
				<NcButton
					variant="primary"
					:disabled="busy || !mandate"
					data-testid="cn-approval-chain-approve-on-behalf"
					@click="act('approved', true)">
					<template #icon>
						<Check :size="18" />
					</template>
					{{ approveLabel }}
				</NcButton>
				<NcButton
					variant="error"
					:disabled="busy || !mandate || reason.trim() === ''"
					data-testid="cn-approval-chain-reject-on-behalf"
					@click="act('rejected', true)">
					<template #icon>
						<Close :size="18" />
					</template>
					{{ rejectLabel }}
				</NcButton>
			</div>
		</template>
	</CnDetailCard>
</template>

<script>
import { CnDetailCard, CnStatusBadge } from '@conduction/nextcloud-vue'
import { getCurrentUser } from '@nextcloud/auth'
import { translate as t } from '@nextcloud/l10n'
import {
	NcButton,
	NcDateTimePickerNative,
	NcLoadingIcon,
	NcSelect,
	NcTextField,
} from '@nextcloud/vue'
import Check from 'vue-material-design-icons/Check.vue'
import Close from 'vue-material-design-icons/Close.vue'
import Signature from 'vue-material-design-icons/Signature.vue'
import {
	completeStepTask,
	grantingOutcome,
	holdRoute,
	isCurrentActor,
	isOverdue,
	listMandates,
	liveStage,
	mayActOnBehalf,
	parseActors,
	readRoute,
	reasonTemplateOptions,
	recordAction,
} from './approvalChainLink.js'
import { leafReportMixin } from './leafReport.js'

/**
 * CnApprovalChainWidget — the live step of a host object's sign-off route,
 * with approve and reject for the person it is waiting on.
 */
export default {
	name: 'CnApprovalChainWidget',

	components: {
		CnDetailCard,
		CnStatusBadge,
		NcButton,
		NcDateTimePickerNative,
		NcLoadingIcon,
		NcSelect,
		NcTextField,
		Check,
		Close,
	},

	mixins: [leafReportMixin],

	props: {
		/** Stable integration id (forwarded from the registry). */
		integrationId: { type: String, default: 'decidiq-approval-chain' },
		/** OpenRegister register id of the HOST object. */
		register: { type: String, default: '' },
		/** OpenRegister schema id of the HOST object. */
		schema: { type: String, default: '' },
		/** UUID of the HOST object the route travels. */
		objectId: { type: [String, Number], default: '' },
		/** Whole integration context, as a fallback when discrete props are absent. */
		integrationContext: { type: Object, default: () => ({}) },
		/** Rendering surface (AD-19). */
		surface: { type: String, default: 'detail-page' },
		/**
		 * Whether the card body is collapsible. Defaulted TRUE deliberately,
		 * matching the decisions leaf beside it: a card that cannot be folded
		 * away is a card that pushes the host's own content off the screen.
		 */
		// eslint-disable-next-line vue/no-boolean-default
		collapsible: { type: Boolean, default: true },
		/**
		 * Ready-made reasons the host offers, `[{ id, name, body }]`. Picking
		 * one fills the reason field; the person can still edit it. Empty, the
		 * picker is not shown. Falls back to `integrationContext.reasonTemplates`.
		 */
		reasonTemplates: { type: Array, default: () => [] },
	},

	data() {
		return {
			stages: [],
			loading: false,
			busy: false,
			error: '',
			reason: '',
			reasonTemplate: null,
			mandates: [],
			mandate: null,
			startPeople: '',
			startDeadline: null,
			startSubstitute: null,
		}
	},

	computed: {
		/**
		 * What this leaf reports to a "linked" card: the route, where it stands.
		 *
		 * @return {object} The report.
		 * @spec openspec/specs/leaves-linked-card/spec.md#requirement-the-decision-leaves-report-a-summary-to-the-linked-card
		 */
		leafReport() {
			const where = this.current ? this.stepLabel : this.concludedLabel
			return {
				count: this.stages.length > 0 ? 1 : 0,
				emptyLabel: this.emptyLabel,
				noun: t('decidiq', 'sign-off route'),
				rows: [{ label: `${this.cardTitle}: ${where}`, icon: 'Signature' }],
			}
		},

		/** @spec openspec/changes/archive/2026-10-10-document-approval-chain-leaf/specs/approval-routes/spec.md (REQ-AR-010) */
		cardTitle() {
			return t('decidiq', 'Parafering')
		},

		/** @spec openspec/changes/archive/2026-10-10-document-approval-chain-leaf/specs/approval-routes/spec.md (REQ-AR-010) */
		cardIcon() {
			return Signature
		},

		/** @spec openspec/changes/archive/2026-10-10-document-approval-chain-leaf/specs/approval-routes/spec.md (REQ-AR-010) */
		hostObjectId() {
			return String(this.objectId || this.integrationContext.objectId || '')
		},

		/** @spec openspec/changes/archive/2026-10-10-document-approval-chain-leaf/specs/approval-routes/spec.md (REQ-AR-010) */
		hostSchema() {
			return String(this.schema || this.integrationContext.schema || '')
		},

		/** @spec openspec/changes/archive/2026-12-07-retire-the-stage-approval-engine/tasks.md */
		hostRegister() {
			return String(this.register || this.integrationContext.register || '')
		},

		/**
		 * The step the route is on.
		 *
		 * @spec openspec/changes/archive/2026-10-10-document-approval-chain-leaf/specs/approval-routes/spec.md (REQ-AR-010)
		 */
		current() {
			return liveStage(this.stages)
		},

		/** @spec openspec/changes/archive/2026-10-10-document-approval-chain-leaf/specs/approval-routes/spec.md (REQ-AR-009) */
		overdue() {
			return isOverdue(this.current)
		},

		/**
		 * Whether to draw the actions. Not the authorisation: see the file
		 * docblock.
		 *
		 * Spec: openspec/changes/document-approval-chain-leaf/specs/approval-routes/spec.md (REQ-AR-010)
		 *
		 * @return {boolean} True when it is this user's turn.
		 * @spec openspec/changes/archive/2026-10-10-document-approval-chain-leaf/specs/approval-routes/spec.md (REQ-AR-010)
		 */
		mayAct() {
			const user = getCurrentUser()
			return (
				String(this.current?.status || '') === 'active'
				&& isCurrentActor(this.current, user && user.uid)
			)
		},

		/**
		 * Whether to offer signing for the step's assignee under a mandate
		 * (#1397). Not the authorisation: ApprovalStageGuard decides that.
		 *
		 * @return {boolean} True when someone else holds the step and this user has a mandate.
		 * @spec openspec/specs/parafering-route-runtime/spec.md
		 */
		mayActForAssignee() {
			const user = getCurrentUser()
			return mayActOnBehalf(this.current, user && user.uid, this.mandates)
		},

		/** @spec openspec/specs/parafering-route-runtime/spec.md */
		onBehalfLabel() {
			return t('decidiq', 'You may sign for {actor} under a mandate.', {
				actor: String(this.current?.assignedPerson || ''),
			})
		},

		/** @spec openspec/specs/parafering-route-runtime/spec.md */
		mandateLabel() {
			return t('decidiq', 'Mandate')
		},

		/** @spec openspec/changes/archive/2026-10-10-document-approval-chain-leaf/specs/approval-routes/spec.md (REQ-AR-008) */
		startActors() {
			return parseActors(this.startPeople)
		},

		/** @spec openspec/specs/approval-routes/spec.md (REQ-AR-016) */
		substituteOptions() {
			return [
				{
					id: 'never',
					label: t('decidiq', 'Do not ask a substitute'),
					value: null,
				},
				{
					id: 'half',
					label: t('decidiq', 'Halfway through each step'),
					value: 0.5,
				},
				{
					id: 'three-quarters',
					label: t('decidiq', 'Three quarters through each step'),
					value: 0.75,
				},
			]
		},

		/** @spec openspec/specs/approval-routes/spec.md (REQ-AR-016) */
		substituteNeedsDeadline() {
			return (
				Boolean(this.startSubstitute && this.startSubstitute.value)
				&& !this.startDeadline
			)
		},

		/** @spec openspec/changes/archive/2026-10-10-document-approval-chain-leaf/specs/approval-routes/spec.md (REQ-AR-008) */
		peopleLabel() {
			return t('decidiq', 'People to ask, in order')
		},

		/** @spec openspec/changes/archive/2026-10-10-document-approval-chain-leaf/specs/approval-routes/spec.md (REQ-AR-008) */
		peopleHelp() {
			return t('decidiq', 'User names, separated by commas')
		},

		/** @spec openspec/changes/archive/2026-10-10-document-approval-chain-leaf/specs/approval-routes/spec.md (REQ-AR-009) */
		deadlineLabel() {
			return t('decidiq', 'Deadline')
		},

		/** @spec openspec/specs/approval-routes/spec.md (REQ-AR-016) */
		substituteLabel() {
			return t('decidiq', 'Also ask the substitute')
		},

		/** @spec openspec/specs/approval-routes/spec.md (REQ-AR-016) */
		substituteDeadlineHint() {
			return t(
				'decidiq',
				'Set a deadline to ask a substitute part way through a step.',
			)
		},

		/** @spec openspec/changes/archive/2026-10-10-document-approval-chain-leaf/specs/approval-routes/spec.md (REQ-AR-008) */
		startLabel() {
			return t('decidiq', 'Start review')
		},

		/** @spec openspec/changes/archive/2026-10-10-document-approval-chain-leaf/specs/approval-routes/spec.md (REQ-AR-010) */
		stepLabel() {
			return t('decidiq', 'Step {step} of {total}', {
				step: Number(this.current?.sequence || 0),
				total: this.stages.length,
			})
		},

		/** @spec openspec/changes/archive/2026-10-10-document-approval-chain-leaf/specs/approval-routes/spec.md (REQ-AR-010) */
		waitingOnLabel() {
			const actor = String(this.current?.assignedPerson || '')
			if (actor === '') {
				return t('decidiq', 'This step has nobody assigned yet.')
			}
			return t('decidiq', 'Waiting on {actor}', { actor })
		},

		/** @spec openspec/changes/archive/2026-10-10-document-approval-chain-leaf/specs/approval-routes/spec.md (REQ-AR-009) */
		dueLabel() {
			const dueAt = String(this.current?.dueAt || '')
			if (dueAt === '') {
				return t('decidiq', 'No term set')
			}
			return t('decidiq', 'Due {date}', {
				date: new Date(dueAt).toLocaleDateString(),
			})
		},

		/** @spec openspec/changes/archive/2026-10-10-document-approval-chain-leaf/specs/approval-routes/spec.md (REQ-AR-009) */
		overdueLabel() {
			return t('decidiq', 'Term passed')
		},

		/** @spec openspec/changes/archive/2026-10-10-document-approval-chain-leaf/specs/approval-routes/spec.md (REQ-AR-010) */
		emptyLabel() {
			return t('decidiq', 'No sign-off route on this object yet.')
		},

		/** @spec openspec/changes/archive/2026-10-10-document-approval-chain-leaf/specs/approval-routes/spec.md (REQ-AR-010) */
		concludedLabel() {
			return t('decidiq', 'Every step of this route has been taken.')
		},

		/** @spec openspec/changes/archive/2026-10-10-document-approval-chain-leaf/specs/approval-routes/spec.md (REQ-AR-010) */
		approveLabel() {
			return t('decidiq', 'Approve')
		},

		/** @spec openspec/changes/archive/2026-10-10-document-approval-chain-leaf/specs/approval-routes/spec.md (REQ-AR-010) */
		rejectLabel() {
			return t('decidiq', 'Reject')
		},

		/** @spec openspec/changes/archive/2026-10-10-document-approval-chain-leaf/specs/approval-routes/spec.md (REQ-AR-010) */
		reasonLabel() {
			return t('decidiq', 'Reason, required to reject')
		},

		/** @spec openspec/specs/approval-routes/spec.md */
		templateLabel() {
			return t('decidiq', 'Start from a template')
		},

		/** @spec openspec/specs/approval-routes/spec.md */
		templateOptions() {
			const given = this.reasonTemplates.length
				? this.reasonTemplates
				: this.integrationContext.reasonTemplates
			return reasonTemplateOptions(given)
		},
	},

	watch: {
		hostObjectId: 'load',
	},

	mounted() {
		this.load()
	},

	methods: {
		/**
		 * Read the route travelling the host object.
		 *
		 * @return {Promise<void>} Nothing.
		 * @spec openspec/changes/archive/2026-10-10-document-approval-chain-leaf/specs/approval-routes/spec.md (REQ-AR-010)
		 */
		async load() {
			if (!this.hostObjectId) {
				this.stages = []
				return
			}
			this.loading = true
			this.error = ''
			try {
				// The run first: a subject sent as a flow reads its run's steps,
				// and old stage rows are history (retire-the-stage-approval-engine 7.1).
				this.stages = (
					await readRoute(
						this.hostObjectId,
						this.hostSchema,
						this.hostRegister,
					)
				).stages
				await this.loadMandates()
			} catch {
				this.error = t('decidiq', 'The sign-off route could not be read.')
			} finally {
				this.loading = false
			}
		},

		/**
		 * Record an action on the live step, through decidiq's controller.
		 *
		 * @param {string} verb The action, `approved` or `rejected`.
		 * @param {boolean} [forAssignee] Sign for the assignee under the chosen mandate.
		 * @return {Promise<void>} Nothing.
		 * @spec openspec/changes/archive/2026-10-10-document-approval-chain-leaf/specs/approval-routes/spec.md (REQ-AR-010)
		 */
		/**
		 * Fill the reason from the picked template; the person may still edit it.
		 *
		 * @param {object|null} option The picked template option.
		 * @return {void}
		 * @spec openspec/specs/approval-routes/spec.md
		 */
		useTemplate(option) {
			if (option && option.body) {
				this.reason = option.body
			}
		},

		async act(verb, forAssignee = false) {
			if (!this.current || this.busy) return
			this.busy = true
			this.error = ''
			try {
				// The button grants or rejects; on a step that runs as a flow the
				// granting verb is the step's own stage type's (advised, endorsed, approved).
				const outcome =
					this.current.task && verb === 'approved'
						? grantingOutcome(this.current)
						: verb
				if (this.current.task && !forAssignee) {
					// A step on a flow is its task: completing it is the act,
					// and OpenRegister refuses anybody the task does not name.
					await completeStepTask(this.current.task, outcome, this.reason)
				} else {
					await recordAction({
						subject: this.hostObjectId,
						subjectSchema: this.hostSchema,
						step: Number(this.current.sequence || 0),
						action: outcome,
						comment: this.reason,
						...(forAssignee && this.mandate
							? {
									onBehalfOf: String(
										this.current.assignedPerson || '',
									),
									mandate: String(this.mandate.id || ''),
								}
							: {}),
					})
				}
				this.reason = ''
				this.mandate = null
				// Re-read rather than patch the local copy: the engine decides
				// which step becomes live next, and guessing it here is how a
				// widget starts disagreeing with the register it is showing.
				await this.load()
			} catch (refusal) {
				// The engine's refusals are the point of the engine, so the
				// signer sees the reason rather than a generic failure.
				this.error = String(
					(refusal
						&& refusal.response
						&& refusal.response.data
						&& refusal.response.data.message)
						|| t('decidiq', 'That action was refused.'),
				)
			} finally {
				this.busy = false
			}
		},

		/**
		 * Read the mandates the current user may sign under, only when the
		 * live step belongs to someone else.
		 *
		 * @return {Promise<void>} Nothing.
		 * @spec openspec/specs/parafering-route-runtime/spec.md
		 */
		async loadMandates() {
			const user = getCurrentUser()
			const uid = user && user.uid
			const stage = this.current
			if (
				!stage
				|| String(stage.status || '') !== 'active'
				|| isCurrentActor(stage, uid)
			) {
				this.mandates = []
				return
			}
			try {
				this.mandates = await listMandates(uid)
			} catch {
				// No mandates readable means nothing to offer; the step itself
				// still renders.
				this.mandates = []
			}
		},

		/**
		 * How a mandate reads in the picker.
		 *
		 * @param {object} option The mandate row.
		 * @return {string} Its subject, or its id.
		 * @spec openspec/specs/parafering-route-runtime/spec.md
		 */
		mandateOptionLabel(option) {
			return String((option && (option.subject || option.id)) || '')
		},

		/**
		 * Start a review route on the host object from the named people.
		 *
		 * @return {Promise<void>} Nothing.
		 * @spec openspec/changes/archive/2026-10-10-document-approval-chain-leaf/specs/approval-routes/spec.md (REQ-AR-008)
		 */
		async startReview() {
			if (
				this.busy
				|| this.startActors.length === 0
				|| this.substituteNeedsDeadline
			)
				return
			this.busy = true
			this.error = ''
			try {
				await holdRoute({
					subject: this.hostObjectId,
					subjectSchema: this.hostSchema,
					subjectRegister: this.hostRegister,
					actors: this.startActors,
					deadline: this.startDeadline
						? new Date(this.startDeadline).toISOString()
						: '',
					askSubstituteAfter:
						(this.startSubstitute && this.startSubstitute.value)
						|| undefined,
				})
				this.startPeople = ''
				this.startDeadline = null
				this.startSubstitute = null
				await this.load()
			} catch (refusal) {
				this.error = String(
					(refusal
						&& refusal.response
						&& refusal.response.data
						&& refusal.response.data.message)
						|| t('decidiq', 'The review could not be started.'),
				)
			} finally {
				this.busy = false
			}
		},
	},
}
</script>

<style scoped>
.cn-approval-chain__step {
	display: flex;
	align-items: center;
	gap: 8px;
	margin-bottom: 4px;
}

.cn-approval-chain__step-number {
	font-weight: bold;
	color: var(--color-main-text);
}

.cn-approval-chain__actor,
.cn-approval-chain__empty,
.cn-approval-chain__done {
	color: var(--color-text-maxcontrast);
	margin: 0 0 8px 0;
}

.cn-approval-chain__error {
	color: var(--color-error);
}

.cn-approval-chain__actions {
	display: flex;
	flex-wrap: wrap;
	align-items: flex-end;
	gap: 8px;
}

.cn-approval-chain__reason {
	flex: 1 1 200px;
}

.cn-approval-chain__empty-text {
	margin: 0 0 8px 0;
}

.cn-approval-chain__start {
	display: flex;
	flex-direction: column;
	gap: 8px;
	max-width: 480px;
}

.cn-approval-chain__hint {
	color: var(--color-text-maxcontrast);
	margin: 0;
}

.cn-approval-chain__on-behalf {
	margin-top: 8px;
}
</style>
