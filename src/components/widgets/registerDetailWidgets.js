// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// Registration module for decidiq's three register-detail catalog widgets
// (register-detail-optimisation, design.md D4). `registerDetailWidgets()`
// (bottom of this file) registers each widget's type into
// @conduction/nextcloud-vue's shared, consumer-extensible
// dashboardWidgetRegistry — the same extension point the library itself uses
// for `chart` / `stats-block` / `table` / `related` — scoped to
// `surfaces: ['detail-page']` and `form: null` (renderer-only, so none of
// the three ever appear in the dashboard Add-widget picker). Called once,
// awaited, from src/main.js before the app mounts.
//
// Also hosts the PURE / stateless algorithms the three widgets render from:
// version ordering, the ondermandaat ancestor-chain cycle-safety model, the
// confidentiality three-stage timeline build, and the shared object-label
// resolver. Kept here rather than inline in each .vue's <script> block so
// they are importable and unit-testable by Vitest without a Vue SFC
// transform — this repo's vitest.config.js runs on plain Vite with no
// @vitejs/plugin-vue registered (consistent with the existing pattern:
// src/views/dashboard/widgets/widgetLogic.js and
// src/components/tabs/useRelationStore.js are the same shape). Each widget
// imports and calls these exact functions — single source of truth, not a
// parallel copy.
//
// `registerDetailWidgets()` itself dynamically imports @conduction/nextcloud-vue
// and the three widget components (see its own docblock for why) so that
// importing THIS module for its pure exports never touches those imports.
//
// @spec openspec/changes/archive/2026-08-19-register-detail-optimisation/design.md#d4-declarative-vs-imperative-decision-adr-031

/**
 * Parse a value that's meant to be a date, tolerant of null/invalid input.
 *
 * @param {Date|string|number|null|undefined} value Candidate date-like value.
 * @return {number} Epoch ms, or `NaN` when unparseable/empty.
 */
export function toTime(value) {
	if (value === null || value === undefined || value === '') return NaN
	return new Date(value).getTime()
}

/**
 * Sort version rows ascending by their effective-date field (REQ-VOR-009 /
 * REQ-GDR-009). Rows with no parseable date sort last (stable), so a
 * concept version with no inwerkingtreding yet still renders instead of
 * disappearing.
 *
 * @param {Array<object>} versions Raw version objects.
 * @param {string} effectiveDateField The content-config field name.
 * @return {Array<object>} A NEW array, sorted ascending.
 */
export function sortVersionsByEffectiveDate(versions, effectiveDateField) {
	const list = Array.isArray(versions) ? versions.slice() : []
	return list.sort((a, b) => {
		const ta = toTime(a && a[effectiveDateField])
		const tb = toTime(b && b[effectiveDateField])
		const aValid = !Number.isNaN(ta)
		const bValid = !Number.isNaN(tb)
		if (aValid && bValid) return ta - tb
		if (aValid) return -1
		if (bValid) return 1
		return 0
	})
}

/**
 * Walk a self-referencing chain upward from `startId`, following
 * `item[parentField]` on each step, and return the ordered ancestor
 * breadcrumb ROOT-first (current object NOT included — callers append it).
 * Defensive against a cycle (never producible via normal save paths — the
 * delegatie-mandaatregister change's save-time guard is what actually
 * prevents one, REQ-DMR-008): a visited-id set stops the walk the moment an
 * id repeats, so a malformed chain renders the partial breadcrumb instead
 * of hanging. Pure / synchronous model of the same algorithm the live
 * widget runs asynchronously one fetch per level (DelegationChainWidget.vue
 * `walkAncestorsAsync`) — kept here so the cycle-safety shape is
 * unit-testable without a store/network mock.
 *
 * @param {Map<string, object>} byId Every candidate object, keyed by
 *   `String(id)`.
 * @param {string} startId The current object's id.
 * @param {string} parentField The self-reference field name.
 * @return {Array<object>} Ordered root-first ancestors (excludes `startId`).
 */
export function walkAncestors(byId, startId, parentField) {
	const chain = []
	const visited = new Set([String(startId)])
	let parentId = byId.has(String(startId))
		? byId.get(String(startId))[parentField]
		: null
	while (
		parentId
		&& byId.has(String(parentId))
		&& !visited.has(String(parentId))
	) {
		const node = byId.get(String(parentId))
		chain.unshift(node)
		visited.add(String(parentId))
		parentId = node[parentField]
	}
	return chain
}

/**
 * Direct children of `currentId` — every item whose `parentField` equals it.
 *
 * @param {Array<object>} all Every candidate object.
 * @param {string} parentField The self-reference field name.
 * @param {string} currentId The current object's id.
 * @return {Array<object>} The matching children, in the given order.
 */
export function findChildren(all, parentField, currentId) {
	const list = Array.isArray(all) ? all : []
	return list.filter(
		(item) => item && String(item[parentField]) === String(currentId),
	)
}

/**
 * Build a `geheimhouding` record's fixed four-step timeline (board
 * DcConfidentiality, confidentiality-term-and-lapse REQ-EMB-023): imposed →
 * sent to the body → ratification (bekrachtiging, or lapsed) → dissolution.
 * Each stage:
 * `{ key, populated, pending, overdue, date, ... }`. A stage with no
 * relevant fields set renders `pending: true` (never omitted, REQ-EMB-010)
 * so the reader sees the full expected sequence. The ratification stage is
 * `overdue` only while `lifecycle === 'imposed'` (an already-ratified or
 * dissolved record is never "overdue" regardless of its stored deadline)
 * and the deadline has passed with no ratification recorded yet. A lapsed
 * record shows the ratification step concluded with `lapsed: true` and the
 * meeting it lapsed at; the dissolution step carries `liftBy` and is
 * overdue once that day passed while the restriction still holds.
 *
 * @param {object} record The geheimhouding object.
 * @param {number} [now] Epoch ms "now" (injectable for deterministic tests).
 * @return {Array<object>} The four ordered stage descriptors.
 * @spec openspec/changes/archive/2026-11-24-confidentiality-term-and-lapse/specs/embargo-geheimhouding/spec.md#requirement-req-emb-023-the-detail-page-shows-the-four-steps-of-the-board
 */
export function buildConfidentialityStages(record, now = Date.now()) {
	const r = record || {}
	return [
		imposedStage(r),
		sentStage(r),
		ratificationStage(r, now),
		dissolutionStage(r, now),
	]
}

/**
 * The stepper of a confidentiality restriction (board DcConfidentiality,
 * REQ-EMB-023): Opgelegd, Bekrachtigd (Vervallen in its place once lapsed),
 * Opgeheven. Each step is `done`, `current`, `planned` or `skipped`: a
 * restriction lifted without ratification skipped that step, and a lapsed
 * one is never lifted.
 *
 * @param {object} record The confidentiality restriction.
 * @return {Array<{key: string, state: string}>} The three steps in order.
 * @spec openspec/changes/archive/2026-11-24-confidentiality-term-and-lapse/specs/embargo-geheimhouding/spec.md#requirement-req-emb-023-the-detail-page-shows-the-four-steps-of-the-board
 */
export function buildConfidentialityStepper(record) {
	const r = record || {}
	const lapsed = r.lifecycle === 'lapsed'
	const reached =
		{ imposed: 0, ratified: 1, lapsed: 1, dissolved: 2 }[r.lifecycle] ?? 0
	const stateOf = (index) => {
		if (index < reached) return 'done'
		return index === reached ? 'current' : 'planned'
	}
	const steps = [
		{ key: 'imposed', state: stateOf(0) },
		{ key: lapsed ? 'lapsed' : 'ratified', state: stateOf(1) },
		{ key: 'dissolved', state: lapsed ? 'skipped' : stateOf(2) },
	]
	if (r.lifecycle === 'dissolved' && !isRatified(r)) {
		steps[1].state = 'skipped'
	}
	return steps
}

/**
 * The header line "Bekrachtiging door <body> uiterlijk <date>" while
 * ratification is open: the restriction is imposed, nothing is ratified and a
 * deadline is set. Null otherwise.
 *
 * @param {object} record The confidentiality restriction.
 * @return {{deadline: string, bodyId: string|null}|null} The deadline and the ratifying body.
 * @spec openspec/changes/archive/2026-11-24-confidentiality-term-and-lapse/specs/embargo-geheimhouding/spec.md#requirement-req-emb-023-the-detail-page-shows-the-four-steps-of-the-board
 */
export function ratificationHeaderLine(record) {
	const r = record || {}
	if (r.lifecycle !== 'imposed' || isRatified(r) || !r.ratificationDeadline) {
		return null
	}
	return { deadline: r.ratificationDeadline, bodyId: r.imposedByBody || null }
}

/**
 * The confidentiality timeline's imposed stage.
 *
 * @param {object} r The geheimhouding object.
 * @return {object} The stage descriptor.
 */
function imposedStage(r) {
	return {
		key: 'imposed',
		populated: Boolean(r.imposedAt),
		pending: !r.imposedAt,
		overdue: false,
		date: r.imposedAt || null,
		decisionId: r.imposingDecision || null,
	}
}

/**
 * The confidentiality timeline's "sent to the body" stage: when and with
 * which agenda item the restricted papers went to the ratifying body
 * (confidentiality-term-and-lapse, REQ-EMB-020). Planned until recorded.
 *
 * @param {object} r The geheimhouding object.
 * @return {object} The stage descriptor.
 * @spec openspec/changes/archive/2026-11-24-confidentiality-term-and-lapse/specs/embargo-geheimhouding/spec.md#requirement-req-emb-023-the-detail-page-shows-the-four-steps-of-the-board
 */
function sentStage(r) {
	const populated = Boolean(r.sentToBodyAt)
	return {
		key: 'sent',
		populated,
		pending: !populated,
		overdue: false,
		date: r.sentToBodyAt || null,
		agendaItemId: r.sentWithAgendaItem || null,
	}
}

/**
 * Whether a ratification date or decision is recorded.
 *
 * @param {object} r The geheimhouding object.
 * @return {boolean} True when ratified.
 */
function isRatified(r) {
	return Boolean(r.ratificationDate || r.ratificationDecision)
}

/**
 * Whether ratification is overdue: the record is still imposed, nothing is
 * ratified and the deadline lies before `now`.
 *
 * @param {object} r The geheimhouding object.
 * @param {number} now Epoch ms "now".
 * @return {boolean} True when overdue.
 */
function isRatificationOverdue(r, now) {
	const deadlineTime = toTime(r.ratificationDeadline)
	return (
		r.lifecycle === 'imposed'
		&& !isRatified(r)
		&& !Number.isNaN(deadlineTime)
		&& deadlineTime < now
	)
}

/**
 * The confidentiality timeline's ratification stage.
 *
 * @param {object} r The geheimhouding object.
 * @param {number} now Epoch ms "now".
 * @return {object} The stage descriptor.
 */
function ratificationStage(r, now) {
	const lapsed = r.lifecycle === 'lapsed'
	const populated = lapsed || isRatified(r)
	return {
		key: 'ratification',
		populated,
		pending: !populated,
		overdue: !lapsed && isRatificationOverdue(r, now),
		lapsed,
		date: lapsed ? r.lapsedAt || null : r.ratificationDate || null,
		deadline: r.ratificationDeadline || null,
		decisionId: r.ratificationDecision || null,
		agendaItemId: r.ratificationAgendaItem || null,
		meetingId: lapsed ? r.lapsedAtMeeting || null : null,
	}
}

/**
 * The confidentiality timeline's dissolution stage.
 *
 * @param {object} r The geheimhouding object.
 * @param now
 * @return {object} The stage descriptor.
 */
function dissolutionStage(r, now) {
	const populated = Boolean(r.liftingDate || r.dissolutionDecision)
	return {
		key: 'dissolution',
		populated,
		pending: !populated,
		overdue: isLiftingOverdue(r, now, populated),
		date: r.liftingDate || null,
		decisionId: r.dissolutionDecision || null,
		conditions: r.liftingConditions || null,
		liftBy: r.liftBy || null,
	}
}

/**
 * Whether the planned lifting is overdue: the restriction still holds
 * (imposed or ratified), nothing lifted it, and its liftBy day has passed.
 * Shown only; the state never changes on the date (REQ-EMB-022).
 *
 * @param {object} r The geheimhouding object.
 * @param {number} now Epoch ms "now".
 * @param {boolean} lifted Whether a lifting is recorded.
 * @return {boolean} True when overdue.
 * @spec openspec/changes/archive/2026-11-24-confidentiality-term-and-lapse/specs/embargo-geheimhouding/spec.md#requirement-req-emb-022-the-planned-end-date-puts-the-lifting-on-the-agenda
 */
export function isLiftingOverdue(r, now, lifted = false) {
	if (lifted || !['imposed', 'ratified'].includes(r?.lifecycle)) return false
	const liftBy = toTime(r.liftBy)
	if (Number.isNaN(liftBy)) return false
	// liftBy is a whole day: overdue from the day after it.
	return liftBy + 24 * 60 * 60 * 1000 <= now
}

/**
 * Resolve a single reference id to a display label via the object store,
 * degrading to the raw id on any failure or missing store (never throws,
 * never blanks). Mirrors the resolution `CnFkResolveCell` uses internally
 * (that component is not part of the library's public barrel export, so
 * this is a small self-contained equivalent rather than a deep import of a
 * library-internal path).
 *
 * @param {object|null} store Object store instance (`fetchObject`,
 *   `registerObjectType`, `objectTypeRegistry`).
 * @param {object} ref The reference to resolve.
 * @param {string} ref.typeSlug The store-registered type slug for this
 *   reference (a local slug; conventionally the schema slug itself).
 * @param {string} ref.schemaSlug OpenRegister schema slug (used only if the
 *   type still needs registering).
 * @param {string} ref.registerSlug OpenRegister register slug (used only if
 *   the type still needs registering).
 * @param {string} ref.id The reference id.
 * @param {string} [ref.labelField] Property to prefer as the label.
 * @return {Promise<string>} The resolved label, or the raw id when
 *   unresolvable.
 */
export async function resolveObjectLabel(store, ref) {
	if (!ref.id) return ''
	if (!store) return String(ref.id)
	try {
		return (await fetchObjectLabel(store, ref)) || String(ref.id)
	} catch {
		return String(ref.id)
	}
}

/**
 * Fetch the referenced object, registering its type first when the store
 * does not know it yet, and read its label.
 *
 * @param {object} store Object store instance.
 * @param {object} ref The reference (see resolveObjectLabel).
 * @return {Promise<string>} The label, or '' when the object has none.
 */
async function fetchObjectLabel(store, ref) {
	const { typeSlug, schemaSlug, registerSlug, id, labelField = 'name' } = ref
	if (!store.objectTypeRegistry || !store.objectTypeRegistry[typeSlug]) {
		store.registerObjectType(typeSlug, schemaSlug, registerSlug)
	}
	const obj = await store.fetchObject(typeSlug, id)
	return obj ? firstLabel(obj, labelField) : ''
}

/**
 * The first non-empty string among the label field, title, name and
 * `@self.name` of an object.
 *
 * @param {object} obj The fetched object.
 * @param {string} labelField Property to prefer as the label.
 * @return {string|undefined} The label, undefined when there is none.
 */
function firstLabel(obj, labelField) {
	const self = obj['@self'] || {}
	return [obj[labelField], obj.title, obj.name, self.name].find(
		(raw) => typeof raw === 'string' && raw !== '',
	)
}

/**
 * A widget's content config merged over its defaults: each key takes the
 * content's value when it is set, else the default.
 *
 * @param {object|null|undefined} content The widget's content config.
 * @param {object} defaults The default per key, in config order.
 * @return {object} The merged config.
 */
export function contentWithDefaults(content, defaults) {
	const set = content || {}
	const merged = {}
	for (const [key, fallback] of Object.entries(defaults)) {
		merged[key] = set[key] || fallback
	}
	return merged
}

/**
 * The value when it is an object, else an empty object.
 *
 * @param {object|string|null|undefined} value The objectData prop.
 * @return {object} The object.
 */
export function plainObject(value) {
	return value && typeof value === 'object' ? value : {}
}

/**
 * The id of the detail page's object: the explicit prop wins, else the id
 * in objectData or its `@self`.
 *
 * @param {string} objectId The objectId prop.
 * @param {object} objectData The objectData prop.
 * @return {string} The id, or ''.
 */
export function detailObjectId(objectId, objectData) {
	const data = plainObject(objectData)
	const self = data['@self'] || {}
	return objectId || data.id || self.id || ''
}

/**
 * Register the three widget types into the shared dashboardWidgetRegistry.
 * Called once from src/main.js, awaited before the app mounts.
 *
 * The `@conduction/nextcloud-vue` import and the three widget-component
 * imports are DYNAMIC (not static top-level imports) so this module stays
 * importable by Vitest for its pure helper functions above: this repo's
 * vitest.config.js runs on plain Vite with no @vitejs/plugin-vue
 * registered, and `@conduction/nextcloud-vue`'s bundle itself re-exports
 * `@nextcloud/vue`, whose package.json declares no root "exports" entry —
 * a static top-level import of either fails Vite's module resolution the
 * moment the file is loaded, even for a test that never touches the
 * registration call. A dynamic `import()` inside this function is only
 * evaluated when the function actually runs, so a spec that imports just
 * the pure exports above never triggers it (confirmed empirically; see
 * tests/vitest/registerDetailWidgets.spec.js). Webpack (this app's actual
 * build) code-splits a dynamic `import()` the same way it would a static
 * one — no behavioural difference in the shipped app.
 *
 * @return {Promise<void>}
 */
export async function registerDetailWidgets() {
	const {
		registerDashboardWidget,
		ConfidentialityStatusTimelineWidget,
		DelegationChainWidget,
		RegisterVersionTimelineWidget,
		DetailSectionsWidget,
		ConfidentialityHeaderWidget,
	} = await loadWidgetModules()

	// `detail-sections` lets ONE tab hold more than one panel
	// (simple-decision-page). It has to be in the shared catalog and not in
	// src/registry.js: the detail page reads `container` from the catalog
	// only, and only a container is handed the schema, the integration
	// context and the app registry its children need.
	registerDashboardWidget('detail-sections', {
		renderer: DetailSectionsWidget,
		form: null,
		container: true,
		surfaces: ['detail-page'],
		displayName: 'Sections',
		icon: 'LibraryOutline',
	})

	registerDashboardWidget('version-timeline', {
		renderer: RegisterVersionTimelineWidget,
		form: null,
		defaultContent: {},
		displayName: 'Version timeline',
		icon: 'Timeline',
		surfaces: ['detail-page'],
		ownsTitle: true,
	})

	registerDashboardWidget('delegation-chain', {
		renderer: DelegationChainWidget,
		form: null,
		defaultContent: {},
		displayName: 'Ondermandaat chain',
		icon: 'Sitemap',
		surfaces: ['detail-page'],
		ownsTitle: true,
	})

	registerDashboardWidget('confidentiality-status-timeline', {
		renderer: ConfidentialityStatusTimelineWidget,
		form: null,
		defaultContent: {},
		displayName: 'Confidentiality status timeline',
		icon: 'ShieldLockOutline',
		surfaces: ['detail-page'],
		ownsTitle: true,
	})

	// The confidentiality page's header row (confidentiality-term-and-lapse
	// REQ-EMB-023): the ratification line and the stepper, placed through
	// the page's `headerWidget`.
	registerDashboardWidget('confidentiality-header', {
		renderer: ConfidentialityHeaderWidget,
		form: null,
		defaultContent: {},
		displayName: 'Confidentiality steps',
		icon: 'ShieldLockOutline',
		surfaces: ['detail-page'],
		ownsTitle: true,
	})
}

/**
 * Load the library's registration function and the five widget components
 * on demand, so a spec that imports only the pure exports never loads them.
 *
 * @return {Promise<object>} registerDashboardWidget and the five components, by name.
 */
async function loadWidgetModules() {
	const [
		{ registerDashboardWidget },
		{ default: ConfidentialityStatusTimelineWidget },
		{ default: DelegationChainWidget },
		{ default: RegisterVersionTimelineWidget },
		{ default: DetailSectionsWidget },
		{ default: ConfidentialityHeaderWidget },
	] = await Promise.all([
		// Only the one export: a bare import() of the index keeps every library
		// export in the first bundle, because webpack cannot see which names the
		// Promise.all destructuring reads.
		import(
			/* webpackExports: ["registerDashboardWidget"] */ '@conduction/nextcloud-vue'
		),
		import('./ConfidentialityStatusTimelineWidget.vue'),
		import('./DelegationChainWidget.vue'),
		import('./RegisterVersionTimelineWidget.vue'),
		import('./DetailSectionsWidget.vue'),
		import('./ConfidentialityHeaderWidget.vue'),
	])
	return {
		registerDashboardWidget,
		ConfidentialityStatusTimelineWidget,
		DelegationChainWidget,
		RegisterVersionTimelineWidget,
		DetailSectionsWidget,
		ConfidentialityHeaderWidget,
	}
}
