/**
 * Entry for the public page of a form open to visitors without an account.
 *
 * @spec openspec/specs/form-and-journey-registry/spec.md
 */
import { loadState } from '@nextcloud/initial-state'
import { createApp, h } from 'vue'
import PublicFormPage from './views/publicForm/PublicFormPage.vue'
import {
	registerLibraryTranslations,
	whenLibraryTranslated,
} from './services/libraryTranslations.js'

import './services/axiosDefaults.js'

// The page renders library components, which translate under their own app id.
const libraryTranslationsReady = registerLibraryTranslations()

const form = loadState('openregister', 'publicForm', null)

const app = createApp({
	render: () => h(PublicFormPage, { form }),
})
whenLibraryTranslated(libraryTranslationsReady, () =>
	app.mount('#openregister-public-form'),
)
