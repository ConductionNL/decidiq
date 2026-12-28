/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Reads a manifest page's widgets and grid placement from the canonical
 * `page.widgets[]` dialect (decidiq#3279), in the shape the wiring tests check:
 * a widget as `{ id, type, title, icon, content, integrationId, component, … }`
 * and a placement as `{ widgetId, gridX, gridY, gridWidth, gridHeight, showTitle }`.
 * Sidebar widgets (`slot: "sidebar"`) are left out: these helpers describe the page body.
 */

/**
 * The page's body widgets, as stored.
 *
 * @param {object|undefined} page A manifest page
 * @return {Array<object>} The body widgets
 */
function bodyWidgets(page) {
	return (page?.widgets ?? []).filter((widget) => widget.slot !== 'sidebar')
}

/**
 * The page's widgets, with their props lifted beside the widget key.
 *
 * @param {object|undefined} page A manifest page
 * @return {Array<object>} The widgets
 */
export function widgetsOf(page) {
	return bodyWidgets(page).map((widget) => {
		const { props = {}, widgetKey, ...rest } = widget
		const { only, ...ownProps } = props
		const lifted = { ...ownProps, ...rest, type: widgetKey }
		if (only !== undefined) {
			lifted.integrationId = only
		}
		return lifted
	})
}

/**
 * The page's grid placements, one per widget that has a grid cell.
 *
 * @param {object|undefined} page A manifest page
 * @return {Array<object>} The placements
 */
export function layoutOf(page) {
	return bodyWidgets(page)
		.filter((widget) => widget.gridX !== undefined || widget.gridY !== undefined)
		.map((widget) => {
			const cell = {
				widgetId: widget.id,
				gridX: widget.gridX,
				gridY: widget.gridY,
				gridWidth: widget.gridWidth,
				gridHeight: widget.gridHeight,
			}
			if (widget.props?.showTitle !== undefined) {
				cell.showTitle = widget.props.showTitle
			}
			return cell
		})
}
