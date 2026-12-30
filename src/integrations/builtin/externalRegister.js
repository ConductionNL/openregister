// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2
/**
 * External register leaf-integration registration
 * (external-register-view-leaf, task 2.2).
 *
 * Registers `external-register` in the shared integration registry with a
 * widget and a tab that show one record of a basisregistratie next to the
 * object that names it. The library's `CnExternalRegisterCard` is used when it
 * ships one; until then OpenRegister's own `ExternalRegisterCard` serves both
 * surfaces as a mount-mode leaf (ADR-066), so it renders on another app's
 * page too. Idempotent like the bookmarks registration.
 *
 * @see ADR-019 — Pluggable Integration Registry
 * @spec openspec/changes/external-register-view-leaf/tasks.md#2-leaf
 */
import { lazyLoader } from '@conduction/nextcloud-vue/dist/esm/utils/lazyLoader.js'
import { t } from '@nextcloud/l10n'

// The card loads on its first render, like the library's own integration
// cards: this module is part of the script Nextcloud loads on every page, and
// a static import put the card's whole tree (NcButton, vue-router and Vue's
// devtools layer among it) in front of every page.
/**
 *
 */
function loadCard() {
	return import(
		/* webpackChunkName: "external-register-card" */ './ExternalRegisterCard.vue'
	)
}
// A Vue-free marker (nextcloud-vue registry-lazy-loader-descriptors): the
// rendering bundle turns it into its own lazy component.
const ExternalRegisterCard = lazyLoader(loadCard, 'ExternalRegisterCard')

/**
 * The card and Vue's `createApp` in the card's own chunk, for the mount mode.
 *
 * @return {Promise<object>} The module: the card as `default`, and `createApp`.
 */
function loadMountableCard() {
	return import(
		/* webpackChunkName: "external-register-card" */ './externalRegisterMount.js'
	)
}

/**
 * The card's own app per host element: the app once mounted, or a pending
 * token while the card's chunk loads (an unmount before it lands wins).
 *
 * @type {WeakMap<Element, object>}
 */
const mounted = new WeakMap()

/**
 * The props the card takes from what the host hands a mount-mode leaf. The
 * host draws the card and its title (`chrome: 'card'`), so the card does not.
 *
 * @param {object} props The host's mount props.
 * @return {object} The card's props.
 */
export function externalRegisterCardProps(props = {}) {
	return {
		schema: String(props.schema ?? ''),
		keyValue: props.keyValue ?? '',
		display: displayList(props.display),
		chromeless: true,
		...registerProp(props.register),
	}
}

/**
 * The display list the host handed over, or none when it is not a list.
 *
 * @param {unknown} display The host's `display` prop.
 * @return {Array} The display list.
 */
function displayList(display) {
	return Array.isArray(display) ? display : []
}

/**
 * The `register` prop when the host named one: a non-empty string.
 *
 * @param {unknown} register The host's `register` prop.
 * @return {object} `{ register }`, or an empty object.
 */
function registerProp(register) {
	if (typeof register === 'string' && register !== '') {
		return { register }
	}
	return {}
}

/**
 * Mount the card as its own Vue app on the host's element.
 *
 * A component handed across bundles renders under the host app's Vue, where
 * this card's own components (NcButton, NcLoadingIcon) do not resolve and the
 * widget stays empty: another app's page (petstore's order page) showed a
 * blank cell. The element is the hand-off (ADR-066), so the card renders in
 * any app's page.
 *
 * @spec openspec/changes/external-register-view-leaf/tasks.md#3-tests
 * @param {Element} el The host's element.
 * @param {object} props The host's mount props.
 * @return {Promise<void>} Settles once the card is mounted (or dropped).
 */
export async function mountExternalRegisterCard(el, props) {
	const token = {}
	mounted.set(el, token)
	// Vue loads with the card, in the card's chunk, not with the every-page script.
	const { default: card, createApp } = await loadMountableCard()
	if (mounted.get(el) !== token) {
		return
	}
	const app = createApp(card, externalRegisterCardProps(props))
	app.mount(el)
	mounted.set(el, app)
}

/**
 * Unmount the card's app from the host's element.
 *
 * @spec openspec/changes/external-register-view-leaf/tasks.md#3-tests
 * @param {Element} el The host's element.
 * @return {void}
 */
export function unmountExternalRegisterCard(el) {
	const app = mounted.get(el)
	mounted.delete(el)
	if (app && typeof app.unmount === 'function') {
		app.unmount()
	}
}

/**
 * What OpenRegister's own card adds to the descriptor: it renders as a
 * mount-mode leaf, with the host drawing its card chrome.
 *
 * @type {object}
 */
const MOUNT_MODE = {
	renderMode: 'mount',
	chrome: 'card',
	mount: mountExternalRegisterCard,
	unmount: unmountExternalRegisterCard,
}

/**
 * The descriptor.
 *
 * @spec openspec/changes/external-register-view-leaf/tasks.md#3-tests
 * @param {object} library The @conduction/nextcloud-vue exports.
 * @param {object} [library.CnExternalRegisterCard] The library card, when it ships one.
 * @return {object} The descriptor.
 */
export function externalRegisterDescriptor({ CnExternalRegisterCard } = {}) {
	if (CnExternalRegisterCard) {
		// The library's card resolves in every app's own bundle.
		return baseDescriptor(CnExternalRegisterCard)
	}
	return {
		...baseDescriptor(ExternalRegisterCard),
		...MOUNT_MODE,
	}
}

/**
 * The descriptor fields every card shares, with `card` as tab and widget.
 *
 * @param {object} card The card component.
 * @return {object} The descriptor.
 */
function baseDescriptor(card) {
	return {
		id: 'external-register',
		label: t('openregister', 'External register'),
		icon: 'DatabaseOutline',
		group: 'data',
		tab: card,
		widget: card,
		defaultSize: { w: 4, h: 3 },
	}
}

/**
 * Register the external register integration into the registry.
 *
 * Registers at once with OpenRegister's own card. It used to import the
 * @conduction/nextcloud-vue barrel first to look for a library card, and that
 * dynamic import fetched a second ~8.6 MB copy of the whole library on every
 * Nextcloud page (this runs from the global script). No library release ships
 * `CnExternalRegisterCard`; when one does, pass it to
 * {@link externalRegisterDescriptor} from a bundle that already holds the library.
 *
 * @spec openspec/changes/external-register-view-leaf/tasks.md#2-leaf
 * @param {object} registry The shared integration registry.
 * @return {void}
 */
export function registerExternalRegisterIntegration(registry) {
	if (!registry || typeof registry.register !== 'function') {
		return
	}

	if (registry.has?.('external-register')) {
		return
	}

	registry.register(externalRegisterDescriptor())
}
