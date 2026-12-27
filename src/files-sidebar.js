/**
 * Files Sidebar Tab Entry Point
 *
 * Registers OpenRegister sidebar tabs in the Nextcloud Files app sidebar.
 * This script is loaded only when the Files app is active, via the
 * FilesSidebarListener event listener.
 *
 * @license EUPL-1.2
 */

import { registerSidebarTab } from '@nextcloud/files'
import { translate as t } from '@nextcloud/l10n'
import { registerAttachAction } from './files/attachAction.js'

import './services/axiosDefaults.js'

/**
 * The integration registry bootstrap and the library translations, loaded once,
 * the first time a tab renders. This entry runs on every page with a Files
 * sidebar (Files, and every app page that embeds it), so none of the tabs'
 * code (several megabytes) is fetched until a tab is opened. The entry is built
 * self-contained (webpack.config.js), so it does not pull OpenRegister's vendor
 * chunk onto the page either: Vue itself comes with the tab (tabApp.js).
 *
 * @type {Promise<void>|null}
 */
let prepared = null

/**
 * Load and run the shared setup the tabs need, once.
 *
 * @return {Promise<void>}
 */
function prepare() {
	if (prepared === null) {
		prepared = Promise.all([
			import(
				/* webpackChunkName: "files-sidebar-app" */ './integrations/bootstrap.js'
			),
			import(
				/* webpackChunkName: "files-sidebar-app" */ './services/libraryTranslations.js'
			),
		]).then(
			([{ ensureIntegrationRegistry }, { registerLibraryTranslations }]) => {
				const libraryTranslationsReady = registerLibraryTranslations()
				ensureIntegrationRegistry()
				// The tab draws after the library's strings arrive: t() is not reactive.
				return Promise.resolve(libraryTranslationsReady).catch(() => {})
			},
		)
	}
	return prepared
}

/**
 * The register objects tab's component, with the shared setup run first.
 *
 * @return {Promise<object>}
 */
function RegisterObjectsTab() {
	return prepare()
		.then(
			() =>
				import(
					/* webpackChunkName: "files-sidebar-app" */ './components/files-sidebar/RegisterObjectsTab.vue'
				),
		)
		.then((module) => module.default)
}

/**
 * The extraction tab's component, with the shared setup run first.
 *
 * @return {Promise<object>}
 */
function ExtractionTab() {
	return prepare()
		.then(
			() =>
				import(
					/* webpackChunkName: "files-sidebar-app" */ './components/files-sidebar/ExtractionTab.vue'
				),
		)
		.then((module) => module.default)
}

/**
 * The conversation tab's component, with the shared setup run first.
 *
 * @return {Promise<object>}
 */
function MailThreadTab() {
	return prepare()
		.then(
			() =>
				import(
					/* webpackChunkName: "files-sidebar-app" */ './components/files-sidebar/MailThreadTab.vue'
				),
		)
		.then((module) => module.default)
}

/**
 * The message tab's component, with the shared setup run first.
 *
 * @return {Promise<object>}
 */
function MailMessageTab() {
	return prepare()
		.then(
			() =>
				import(
					/* webpackChunkName: "files-sidebar-app" */ './components/files-sidebar/MailMessageTab.vue'
				),
		)
		.then((module) => module.default)
}

// The Files action "Add to object" (files-leaf-save-to-object). Registered at
// load, before Files renders its file list, as Files expects of an action.
registerAttachAction()

// MDI icon SVG paths (inline to avoid icon library dependency).
// database-outline
const databaseOutlineIcon =
	'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M12 3C7.58 3 4 4.79 4 7V17C4 19.21 7.59 21 12 21S20 19.21 20 17V7C20 4.79 16.42 3 12 3M18 17C18 17.5 15.87 19 12 19S6 17.5 6 17V14.77C7.61 15.55 9.72 16 12 16S16.39 15.55 18 14.77V17M18 12.45C16.7 13.4 14.42 14 12 14C9.58 14 7.3 13.4 6 12.45V9.64C7.47 10.47 9.61 11 12 11C14.39 11 16.53 10.47 18 9.64V12.45M12 9C8.13 9 6 7.5 6 7S8.13 5 12 5C15.87 5 18 6.5 18 7S15.87 9 12 9Z" /></svg>'

// text-box-search-outline
const textBoxSearchOutlineIcon =
	'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M15.5 12C18 12 20 14 20 16.5C20 17.38 19.75 18.21 19.31 18.9L22.39 22L21 23.39L17.88 20.32C17.19 20.75 16.37 21 15.5 21C13 21 11 19 11 16.5C11 14 13 12 15.5 12M15.5 14C14.12 14 13 15.12 13 16.5C13 17.88 14.12 19 15.5 19C16.88 19 18 17.88 18 16.5C18 15.12 16.88 14 15.5 14M5 3H19C20.11 3 21 3.89 21 5V13.03C20.5 12.23 19.81 11.54 19 11V5H5V19H9.5C9.81 19.75 10.26 20.42 10.81 21H5C3.89 21 3 20.11 3 19V5C3 3.89 3.89 3 5 3M7 7H17V9H7V7M7 11H12.03C11.23 11.5 10.54 12.19 10 13H7V11M7 15H9.17C9.06 15.5 9 16 9 16.5V17H7V15Z" /></svg>'

// email-multiple-outline
const emailMultipleOutlineIcon =
	'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M21 3H7C5.9 3 5 3.9 5 5V15C5 16.1 5.9 17 7 17H21C22.1 17 23 16.1 23 15V5C23 3.9 22.1 3 21 3M21 15H7V7L14 11L21 7V15M14 9L7 5H21L14 9M3 19H19V21H3C1.9 21 1 20.1 1 19V8H3V19Z" /></svg>'

// email-outline
const emailOutlineIcon =
	'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M22 6C22 4.9 21.1 4 20 4H4C2.9 4 2 4.9 2 6V18C2 19.1 2.9 20 4 20H20C21.1 20 22 19.1 22 18V6M20 6L12 11L4 6H20M20 18H4V8L12 13L20 8V18Z" /></svg>'

/**
 * How a tab mounts: the element keys it keeps its state under (its Vue app,
 * its props, and the turn counter that lets a later mount or destroy win over
 * a load still on its way) and the loader of its component.
 *
 * @param {{slot: string, component: function(): Promise<object>}} tab The tab
 * @return {{appKey: string, propsKey: string, turnKey: string, load: function(): Promise<object>}} The tab's mount state
 */
function tabState(tab) {
	return {
		appKey: `_${tab.slot}App`,
		propsKey: `_${tab.slot}Props`,
		turnKey: `_${tab.slot}Turn`,
		load: tab.component,
	}
}

/**
 * Mount a tab's Vue app inside an element for a file. Vue and the component
 * load first (tabApp.js); the mount is dropped when another mount or an
 * unmount came in meanwhile.
 *
 * @param {{el: HTMLElement, fileId: number}} target The element the app renders inside, and the file shown
 * @param {{appKey: string, propsKey: string, turnKey: string, load: function(): Promise<object>}} keys The tab's mount state
 * @return {Promise<void>}
 */
async function mountTab({ el, fileId }, keys) {
	const turn = (el[keys.turnKey] || 0) + 1
	el[keys.turnKey] = turn
	el[keys.propsKey] = { fileId }
	const { mountTabApp } = await import(
		/* webpackChunkName: "files-sidebar-app" */ './files-sidebar/tabApp.js'
	)
	await mountTabApp({
		el,
		appKey: keys.appKey,
		propsKey: keys.propsKey,
		load: keys.load,
		isCurrent: () => el[keys.turnKey] === turn,
	})
}

/**
 * Unmount a tab's Vue app, and void a mount still on its way.
 *
 * @param {HTMLElement} el The element the app renders inside
 * @param {{appKey: string, propsKey: string, turnKey: string}} keys The tab's mount state
 * @return {void}
 */
function unmountTab(el, keys) {
	el[keys.turnKey] = (el[keys.turnKey] || 0) + 1
	if (el[keys.appKey]) {
		el[keys.appKey].unmount()
	}
	el[keys.appKey] = null
	el[keys.propsKey] = null
}

/**
 * A Files sidebar tab that renders a Vue component for the file shown.
 *
 * The app and its props are kept on the sidebar's element, under
 * `_<slot>App` and `_<slot>Props`. Vue and the component load on the first
 * mount (tabApp.js); a destroy or a second mount before they arrive wins.
 *
 * @param {{id: string, name: string, icon: string, component: function(): Promise<object>, slot: string, enabled?: function(object): boolean}} tab The tab
 * @return {object} The Files sidebar tab
 */
/**
 * The legacy Files sidebar, absent on Nextcloud 33 and later. Read through
 * `window` so the lint rule for globals removed in Nextcloud 33 does not flag
 * the guarded legacy path; callers check for it first.
 *
 * @return {object|undefined} The sidebar object, if the server still has one
 */
function legacySidebar() {
	return window.OCA?.Files?.Sidebar
}

/**
 *
 * @param tab
 */
function vueTab(tab) {
	const keys = tabState(tab)
	return new (legacySidebar().Tab)({
		id: tab.id,
		name: tab.name,
		icon: tab.icon,

		// ⚠️ Vue 3's `mount(el)` renders INSIDE `el`; the Files sidebar owns `el`.
		async mount(el, fileInfo) {
			await mountTab({ el, fileId: fileInfo.id }, keys)
		},

		async update(el, fileInfo) {
			if (el[keys.propsKey]) {
				el[keys.propsKey].fileId = fileInfo.id
			}
		},

		destroy(el) {
			unmountTab(el, keys)
		},

		enabled(fileInfo) {
			return !!fileInfo && (!tab.enabled || tab.enabled(fileInfo))
		},
	})
}

/**
 * Show the node a tab element was handed: mount the tab's app for it, or,
 * when it is mounted or a mount is on its way, pass the new file on. Nothing
 * happens while the element is detached or has no node.
 *
 * @param {HTMLElement} el The tab element
 * @param {{appKey: string, propsKey: string, turnKey: string, load: function(): Promise<object>}} keys The tab's mount state
 * @return {void}
 */
function showTabNode(el, keys) {
	const fileId = el._orNode?.fileid
	if (!el.isConnected || !fileId) {
		return
	}
	if (el[keys.propsKey]) {
		el[keys.propsKey].fileId = fileId
		return
	}
	mountTab({ el, fileId }, keys)
}

/**
 * The custom element class of a tab in Nextcloud 34's Files sidebar.
 *
 * @param {{appKey: string, propsKey: string, turnKey: string, load: function(): Promise<object>}} keys The tab's mount state
 * @return {typeof HTMLElement} The element class
 */
function tabElementClass(keys) {
	return class extends HTMLElement {
		set node(node) {
			this._orNode = node
			this.show()
		}

		get node() {
			return this._orNode
		}

		connectedCallback() {
			this.show()
		}

		disconnectedCallback() {
			unmountTab(this, keys)
		}

		show() {
			showTabNode(this, keys)
		}
	}
}

/**
 * Whether a tab shows for the Nextcloud 34 sidebar's context: it needs a
 * node, and the tab's own test, if any, on that node as a file.
 *
 * @param {{enabled?: function(object): boolean}} tab The tab
 * @param {{node?: object}|null} context The sidebar's context
 * @return {boolean} Whether the tab shows
 */
function sidebarTabEnabled(tab, context) {
	const node = context?.node
	if (!node) {
		return false
	}
	return (
		!tab.enabled
		|| tab.enabled({ id: node.fileid, name: node.basename, mimetype: node.mime })
	)
}

/**
 * The same tab for Nextcloud 34's Files sidebar, which has no
 * `OCA.Files.Sidebar` any more: a tab there is a custom element the sidebar
 * creates and hands the shown node (`node`, with `fileid`) as a property.
 *
 * The element mounts the tab's Vue app inside itself the first time it is
 * connected with a node, passes a later node on as the `fileId` prop, and
 * unmounts when the sidebar removes it.
 *
 * @param {{id: string, name: string, icon: string, component: function(): Promise<object>, slot: string, enabled?: function(object): boolean}} tab The tab
 * @param {number} order Where the tab sits among the sidebar's tabs
 * @return {void}
 */
function webComponentTab(tab, order) {
	const tagName = `${tab.id}-tab`
	if (!window.customElements.get(tagName)) {
		window.customElements.define(tagName, tabElementClass(tabState(tab)))
	}

	registerSidebarTab({
		id: tab.id,
		displayName: tab.name,
		iconSvgInline: tab.icon,
		order,
		tagName,
		enabled: (context) => sidebarTabEnabled(tab, context),
	})
}

/**
 * The tab listing the register objects a file belongs to.
 *
 * @return {object} The Files sidebar tab
 */
function objectsTab() {
	return vueTab(objectsTabDefinition())
}

/**
 * What the objects tab is: id, name, icon, component and when it shows.
 *
 * @return {object} The tab definition
 */
function objectsTabDefinition() {
	return {
		id: 'openregister-objects',
		name: t('openregister', 'Register objects'),
		icon: databaseOutlineIcon,
		component: RegisterObjectsTab,
		slot: 'registerObjects',
	}
}

/**
 * The tab showing a file's extraction and metadata.
 *
 * @return {object} The Files sidebar tab
 */
function extractionTab() {
	return vueTab(extractionTabDefinition())
}

/**
 * What the extraction tab is: id, name, icon, component and when it shows.
 *
 * @return {object} The tab definition
 */
function extractionTabDefinition() {
	return {
		id: 'openregister-extraction',
		name: t('openregister', 'Extraction'),
		icon: textBoxSearchOutlineIcon,
		component: ExtractionTab,
		slot: 'extraction',
	}
}

/**
 * Whether a file is a collected mail.
 *
 * @param {object} fileInfo The file shown
 * @return {boolean} True for an `.eml` file
 */
function isMail(fileInfo) {
	return /\.eml$/i.test(fileInfo.name || '')
}

/**
 * The tab showing the conversation a collected mail belongs to.
 *
 * @return {object} The Files sidebar tab
 * @spec openspec/specs/integration-email/spec.md#requirement-a-message-is-read-with-the-messages-around-it-req-rth-011
 */
function mailThreadTab() {
	return vueTab(mailThreadTabDefinition())
}

/**
 * What the mailThread tab is: id, name, icon, component and when it shows.
 *
 * @return {object} The tab definition
 */
function mailThreadTabDefinition() {
	return {
		id: 'openregister-conversation',
		name: t('openregister', 'Conversation'),
		icon: emailMultipleOutlineIcon,
		component: MailThreadTab,
		slot: 'mailThread',
		enabled: isMail,
	}
}

/**
 * The tab showing a collected mail, remote references held until the reader allows them.
 *
 * @return {object} The Files sidebar tab
 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-content-does-not-leave-to-an-unverified-address-or-fetch-remote-references-unasked-req-ihc-004
 */
function mailMessageTab() {
	return vueTab(mailMessageTabDefinition())
}

/**
 * What the mailMessage tab is: id, name, icon, component and when it shows.
 *
 * @return {object} The tab definition
 */
function mailMessageTabDefinition() {
	return {
		id: 'openregister-message',
		name: t('openregister', 'Message'),
		icon: emailOutlineIcon,
		component: MailMessageTab,
		slot: 'mailMessage',
		enabled: isMail,
	}
}

/**
 * Register the OpenRegister sidebar tabs in the Files app.
 *
 * Uses the OCA.Files.Sidebar.registerTab() API following the mount/update/destroy
 * lifecycle pattern used by core Nextcloud tabs (comments, versions).
 */
document.addEventListener('DOMContentLoaded', () => {
	// Nextcloud 34 has no OCA.Files.Sidebar: its tabs are custom elements.
	if (!window.OCA?.Files?.Sidebar) {
		webComponentTab(objectsTabDefinition(), 70)
		webComponentTab(extractionTabDefinition(), 71)
		webComponentTab(mailThreadTabDefinition(), 72)
		webComponentTab(mailMessageTabDefinition(), 73)
		return
	}

	// Register Objects Tab
	legacySidebar().registerTab(objectsTab())

	// Extraction & Metadata Tab
	legacySidebar().registerTab(extractionTab())

	// Conversation Tab, for collected `.eml` files only
	legacySidebar().registerTab(mailThreadTab())

	// Message Tab, for collected `.eml` files only
	legacySidebar().registerTab(mailMessageTab())
})
