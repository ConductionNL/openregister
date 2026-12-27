/**
 * Mail Sidebar entry point.
 *
 * This script is injected into the Nextcloud Mail app via OCP\Util::addScript().
 * It creates a container element and mounts the Vue sidebar component.
 *
 * @package
 *
 * @spec openspec/specs/mail-sidebar/spec.md#requirement-webpack-entry-point-for-mail-sidebar-bundle
 * @spec openspec/specs/mail-sidebar/spec.md
 */

import { isMessageView } from './mail-sidebar/mailUrl.js'

import './services/axiosDefaults.js'

/**
 * Load the sidebar app: Vue, the translation functions, the component, the
 * library translations and the integration registry bootstrap. This entry
 * runs on every Mail page and imports nothing itself, so the app's code
 * (several megabytes) is fetched only once a message is open: the panel and
 * its button are hidden everywhere else.
 *
 * @return {Promise<{MailSidebar: object, createApp: (component: object) => object, t: (app: string, text: string, vars?: object) => string, n: (app: string, singular: string, plural: string, count: number, vars?: object) => string}>} What the mount needs.
 *
 * @spec openspec/specs/mail-sidebar/spec.md#requirement-webpack-entry-point-for-mail-sidebar-bundle
 */
async function loadSidebarApp() {
	const [{ createApp }, l10n] = await loadRuntime()
	const [
		{ default: MailSidebar },
		{ ensureIntegrationRegistry },
		{ registerLibraryTranslations },
	] = await loadAppModules()
	// The library's labels follow the reader's language, and any sub-component
	// that uses useIntegrationRegistry() sees the populated singleton even when
	// the user lands directly on the Mail app. Both are idempotent (ADR-019).
	const libraryTranslationsReady = registerLibraryTranslations()
	ensureIntegrationRegistry()
	// Mount after the library's strings arrive: t() is not reactive.
	await Promise.resolve(libraryTranslationsReady).catch(() => {})
	return { MailSidebar, createApp, t: l10n.translate, n: l10n.translatePlural }
}

/**
 * Load Vue and the translation functions.
 *
 * @return {Promise<Array<object>>} The `vue` and `@nextcloud/l10n` modules.
 * @spec exclude helper of loadSidebarApp
 */
function loadRuntime() {
	return Promise.all([
		import(/* webpackChunkName: "mail-sidebar-app" */ 'vue'),
		import(/* webpackChunkName: "mail-sidebar-app" */ '@nextcloud/l10n'),
	])
}

/**
 * Load the sidebar component, the integration bootstrap and the library translations.
 *
 * @return {Promise<Array<object>>} The three modules.
 * @spec exclude helper of loadSidebarApp
 */
function loadAppModules() {
	return Promise.all([
		import(
			/* webpackChunkName: "mail-sidebar-app" */ './mail-sidebar/MailSidebar.vue'
		),
		import(
			/* webpackChunkName: "mail-sidebar-app" */ './integrations/bootstrap.js'
		),
		import(
			/* webpackChunkName: "mail-sidebar-app" */ './services/libraryTranslations.js'
		),
	])
}

// How often the entry looks for an open message: Mail navigates with
// pushState, which fires no event (the sidebar's own observer polls the same way).
const MESSAGE_POLL_INTERVAL = 500

/**
 * Call back once the page shows an open message: at once when it already
 * does, otherwise on the first navigation to one.
 *
 * @param {() => void} callback Called once, with no arguments.
 * @return {void}
 *
 * @spec openspec/specs/mail-sidebar/spec.md#requirement-webpack-entry-point-for-mail-sidebar-bundle
 */
function whenMessageOpens(callback) {
	if (isMessageView(window.location)) {
		callback()
		return
	}
	let timer = null
	const check = () => {
		if (!isMessageView(window.location)) {
			return
		}
		clearInterval(timer)
		window.removeEventListener('hashchange', check)
		window.removeEventListener('popstate', check)
		callback()
	}
	window.addEventListener('hashchange', check)
	window.addEventListener('popstate', check)
	timer = setInterval(check, MESSAGE_POLL_INTERVAL)
}

const MOUNT_RETRY_INTERVAL = 1000
const MOUNT_MAX_RETRIES = 30
const SIDEBAR_ROOT_ID = 'openregister-mail-sidebar'

/**
 * Verify that we're on a Mail app page before mounting.
 *
 * We can't rely on Mail-owned DOM elements existing because Vue destroys its
 * root container during re-renders, so instead we check whether the Mail
 * initial-state is present in the page.
 *
 * @return {boolean} True if the Mail app is initialising.
 *
 * @spec openspec/specs/mail-sidebar/spec.md#requirement-webpack-entry-point-for-mail-sidebar-bundle
 * @spec openspec/specs/mail-sidebar/spec.md
 */
function isMailAppPage() {
	return !!document.getElementById('initial-state-mail-accounts')
}

/**
 * Mount the Vue sidebar application directly onto document.body.
 *
 * We MUST NOT mount inside any Vue-managed container (#content, #content-vue,
 * #app-content-vue) because the parent Vue app destroys its DOM children on
 * re-renders, taking our sidebar with it.
 *
 * @spec openspec/specs/mail-sidebar/spec.md
 */
function mountSidebar() {
	let retries = 0

	const tryMount = () => {
		if (!isMailAppPage()) {
			retries++
			retryOrGiveUp(retries, tryMount)
			return
		}

		mountUnlessPresent()
	}

	tryMount()
}

/**
 * Schedule another mount attempt, or give up once the retries are spent.
 *
 * @param {number} retries The attempts made so far.
 * @param {() => void} tryMount The attempt to schedule.
 *
 * @spec openspec/specs/mail-sidebar/spec.md
 */
function retryOrGiveUp(retries, tryMount) {
	if (retries < MOUNT_MAX_RETRIES) {
		setTimeout(tryMount, MOUNT_RETRY_INTERVAL)
		return
	}
	// eslint-disable-next-line no-console
	console.debug('[OpenRegister] Not a Mail page, skipping sidebar injection')
}

/**
 * Mount the sidebar when the next message opens, unless it is already there.
 *
 * @spec openspec/specs/mail-sidebar/spec.md
 */
function mountUnlessPresent() {
	// Check if already mounted (works for both expanded and collapsed sidebar).
	if (document.getElementById(SIDEBAR_ROOT_ID)) {
		// eslint-disable-next-line no-console
		console.debug('[OpenRegister] Sidebar already mounted')
		return
	}

	whenMessageOpens(mountSidebarApp)
}

/**
 * Create the sidebar's host on document.body and mount the app into it; a
 * failed mount is logged.
 *
 * @return {Promise<object|undefined>} The app, when it mounted.
 */
async function mountSidebarApp() {
	// Claim the host first, so a second tryMount() during the load sees it.
	const host = document.createElement('div')
	host.id = SIDEBAR_ROOT_ID
	document.body.appendChild(host)
	try {
		const app = mountInto(host, await loadSidebarApp())
		// eslint-disable-next-line no-console
		console.info('[OpenRegister] Mail sidebar mounted successfully')
		return app
	} catch (err) {
		host.remove()
		console.error('[OpenRegister] Mail sidebar mount failed:', err)
	}
}

/**
 * Create the sidebar app and mount it into its host.
 *
 * @param {HTMLElement} host The element the app mounts into.
 * @param {object} loaded The lazily loaded sidebar component, createApp and the l10n helpers.
 * @return {object} The mounted app.
 */
function mountInto(host, loaded) {
	// Vue 2 allowed `$mount()` with no argument — it rendered off-DOM
	// and exposed the result as `app.$el`, which the caller then
	// appended. Vue 3's `mount()` REQUIRES a host element and returns
	// the root component instance, not the element, so create the host
	// ourselves, give it the id, attach it, and mount into it.
	const app = loaded.createApp(loaded.MailSidebar)
	// ⚠️ Vue 2's `Vue.mixin()` was GLOBAL, so main.js's single call
	// reached every instance on the page. Vue 3's `app.mixin()` is
	// per-app — each entry bundle must install `t`/`n` itself.
	app.mixin({ methods: { t: loaded.t, n: loaded.n } })
	app.mount(host)
	return app
}

// Wait for DOM to be ready.
if (document.readyState === 'loading') {
	document.addEventListener('DOMContentLoaded', mountSidebar)
} else {
	mountSidebar()
}
