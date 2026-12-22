import { loadState } from '@nextcloud/initial-state'
import { translate, translatePlural } from '@nextcloud/l10n'
import { createPinia } from 'pinia'
import { createApp, h } from 'vue'
import Settings from './views/settings/Settings.vue'
import { ensureIntegrationRegistry } from './integrations/bootstrap.js'
import {
	registerLibraryTranslations,
	whenLibraryTranslated,
} from './services/libraryTranslations.js'
import {
	moveSectionAnchorToTab,
	scrollToWhenDrawn,
} from './views/settings/adminTabFragment.js'

import './services/axiosDefaults.js'

// Register nextcloud-vue's own catalogue before anything renders, so the
// library's labels follow the reader's language on this page too.
const libraryTranslationsReady = registerLibraryTranslations()

// Bootstrap the integration registry on the admin-settings bundle too —
// any sub-component that calls useIntegrationRegistry() needs the registry
// populated before render. Idempotent. See ADR-019.
ensureIntegrationRegistry()

// A link written before the page had tabs names a section (`#api-tokens`):
// open the tab that holds it, then bring the section into view once drawn.
const linkedSection = moveSectionAnchorToTab(window)

// Create Pinia instance
const pinia = createPinia()

// Read push status from PHP initial state (provided by OpenRegisterAdmin::getForm()).
const pushStatus = loadState('openregister', 'push_status', 'not_installed')

const app = createApp({
	render: () => h(Settings, { pushStatus }),
})

app.mixin({
	methods: {
		t: translate,
		n: translatePlural,
	},
})
app.use(pinia)
whenLibraryTranslated(libraryTranslationsReady, () => app.mount('#settings'))
scrollToWhenDrawn(linkedSection)
