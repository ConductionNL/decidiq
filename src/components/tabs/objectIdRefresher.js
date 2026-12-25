/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * The objectId prop and refresher the refresh-style detail tabs share: the
 * same as `objectIdLoader`, for a tab that reads its object in `refresh()`.
 */

import { objectIdMixin } from './objectIdMixin.js'

export const objectIdRefresher = objectIdMixin('refresh')
