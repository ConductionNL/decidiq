/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * The objectId prop and watcher the detail tabs share, for whichever method
 * the tab reads its object with (`load()` or `refresh()`).
 */

/**
 * Build the mixin that declares `objectId` and calls the named method on
 * creation and whenever the page hands the tab another object.
 *
 * @param {string} method The tab method that reads the object.
 *
 * @return {object} The mixin.
 */
export function objectIdMixin(method) {
	return {
		props: {
			objectId: { type: [String, Number], default: '' },
		},

		watch: {
			objectId: {
				immediate: true,
				handler() {
					this[method]()
				},
			},
		},
	}
}
