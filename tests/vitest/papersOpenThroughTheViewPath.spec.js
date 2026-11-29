/**
 * SPDX-FileCopyrightText: 2026 Conduction / Decidiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Documents leaf of an agenda item and of a meeting opens a paper only
 * through decidiq's paper view path, so an opening under an active
 * confidentiality restriction is recorded (RestrictedPaperViews) and the
 * paper is watermarked. Without `viewUrl` the leaf opens the file straight
 * from OpenRegister in the Viewer and no decidiq code sees the reading.
 *
 * @spec openspec/changes/embargo-geheimhouding/specs/embargo-geheimhouding/spec.md#requirement-req-emb-007-view-audit-trail-for-stukken-under-geheimhouding
 */
import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const manifest = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src', 'manifest.json'), 'utf8'),
)
const routes = fs.readFileSync(path.join(ROOT, 'appinfo', 'routes.php'), 'utf8')

function widget(pageId, widgetId) {
	const page = (manifest.pages || []).find((p) => p.id === pageId)
	return ((page?.config || {}).widgets || []).find((w) => w.id === widgetId)
}

function pageOf(widgetId) {
	return (manifest.pages || []).find((p) =>
		((p.config || {}).widgets || []).some((w) => w.id === widgetId),
	)
}

describe('papers open through the paper view path', () => {
	it.each([
		['agenda-files', 'agenda-item'],
		['meeting-files', 'meeting'],
	])('%s names the view path for %s', (widgetId, schema) => {
		const page = pageOf(widgetId)
		expect(page, `${widgetId} is on a page`).toBeTruthy()
		const w = widget(page.id, widgetId)
		expect(w.integrationId).toBe('files')
		expect(w.props?.viewUrl).toBe(
			`/apps/decidiq/api/papers/${schema}/{objectId}/{fileId}/view`,
		)
	})

	it('the path is the route PaperController::view answers', () => {
		expect(routes).toContain(
			"'name' => 'paper#view', 'url' => '/api/papers/{schema}/{objectId}/{fileId}/view', 'verb' => 'GET'",
		)
		const controller = fs.readFileSync(
			path.join(ROOT, 'lib', 'Controller', 'PaperController.php'),
			'utf8',
		)
		expect(controller).toContain(
			"in_array($schema, ['agenda-item', 'meeting'], true)",
		)
	})
})
