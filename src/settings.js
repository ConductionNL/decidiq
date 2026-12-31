// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

import { registerTranslations } from '@conduction/nextcloud-vue'
import {
	loadTranslations,
	translatePlural as n,
	translate as t,
} from '@nextcloud/l10n'
import { createApp } from 'vue'
import AdminRoot from './views/settings/AdminRoot.vue'
import pinia from './pinia.js'
import { whenLibraryTranslated } from './utils/whenLibraryTranslated.js'

// The library's own catalogue (version card, shell chrome). main.js registers
// it for the app pages; this entry is a separate bundle.
const libraryTranslationsReady = registerTranslations({ appId: 'decidiq' })

// v4 of @nextcloud/l10n dropped the callback argument; mount after the promise
// settles, and also when the catalogue fails to load (strings fall back to English).
/**
 * Mount the admin root once the app catalogue has settled.
 */
function mountAdmin() {
	const app = createApp(AdminRoot)
	// Vue 3 (ADR-066): t/n install on globalProperties (was Vue.mixin).
	app.config.globalProperties.t = t
	app.config.globalProperties.n = n
	app.use(pinia)
	whenLibraryTranslated(libraryTranslationsReady, () =>
		app.mount('#decidiq-settings'),
	)
}

loadTranslations('decidiq').then(mountAdmin, mountAdmin)
