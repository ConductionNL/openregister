/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The admin page keeps its open tab in the address fragment (`#<tab id>`,
 * `CnAdminSettingsShell` `tabInFragment`). Links written before the page had
 * tabs point at a section instead (`#api-tokens`, `#section-llm`: the
 * connections declaration, the import dialog, bookmarks). These helpers turn
 * such an address into the tab that holds the section before the page mounts,
 * and bring the section into view once its tab has drawn.
 *
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/admin-settings/spec.md#requirement-an-older-section-link-opens-the-tab-that-holds-the-section
 */

/** The tab ids of the admin page, in strip order (the fragment; never renamed). */
export const ADMIN_TAB_IDS = Object.freeze(['general', 'access', 'flows', 'retention', 'search', 'notifications', 'cache', 'integrations', 'monitoring'])

/** The element id a section draws, and the tab that holds it. */
export const SECTION_TABS = Object.freeze({
	'register-descriptors': 'general',
	'default-organisation': 'access',
	'api-tokens': 'access',
	'working-calendars': 'flows',
	'log-integrity': 'retention',
	'edepot-host-key': 'retention',
	'search-configuration': 'search',
	'section-text-extraction': 'search',
	'section-llm': 'search',
	translation: 'search',
	'push-notifications': 'notifications',
	'notification-rule-reach': 'notifications',
	'declared-credential-providers': 'integrations',
	'federated-config-trust': 'integrations',
	'export-keys': 'integrations',
	'integration-registry': 'integrations',
})

/**
 * Rewrite `#<section id>` to `#<tab id>` without a new history entry.
 *
 * An address that already names a tab, names nothing, or names an element no
 * section draws is left as it is.
 *
 * @param {Window} win The window whose address is read and replaced.
 * @return {string} The section id the old address pointed at, or '' when nothing changed.
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/admin-settings/spec.md#requirement-an-older-section-link-opens-the-tab-that-holds-the-section
 */
export function moveSectionAnchorToTab(win = globalThis.window) {
	if (!win?.location || !win.history?.replaceState) {
		return ''
	}
	const anchor = decodeURIComponent(String(win.location.hash || '').replace(/^#/, ''))
		|| linkedSectionAnchor(win.location.href)
	if (anchor === '' || ADMIN_TAB_IDS.includes(anchor)) {
		return ''
	}
	const tab = Object.hasOwn(SECTION_TABS, anchor) ? SECTION_TABS[anchor] : null
	if (tab === null) {
		return ''
	}
	const url = new URL(win.location.href)
	url.hash = '#' + tab
	win.history.replaceState(win.history.state, '', url.toString())
	return anchor
}

/** The `section` query values a deep link may carry, and the section anchor each opens. */
export const LINKED_SECTIONS = Object.freeze({
	calendars: 'working-calendars',
})

/**
 * The section anchor a deep link's `section` query names (the term diagnostic's
 * `?section=calendars&calendar=…` link), or '' when it names none.
 *
 * @param {string} href The page address.
 * @return {string} The section anchor.
 * @spec openspec/specs/flow-business-timers/spec.md#requirement-the-diagnostic-is-reachable-from-the-calendar-admin-page-and-by-deep-link
 */
export function linkedSectionAnchor(href) {
	let section
	try {
		section = new URL(href).searchParams.get('section') ?? ''
	} catch {
		return ''
	}
	return Object.hasOwn(LINKED_SECTIONS, section) ? LINKED_SECTIONS[section] : ''
}

/**
 * Scroll the element with this id into view as soon as it exists, and keep it
 * there while the tab settles. A lazy tab draws its panel a few frames after
 * mount, so this looks again on each animation frame, up to `frames` times,
 * then gives up quietly. Once found, the cards above it still load and grow
 * (Text extraction above LLM configuration), which pushed the section out of
 * view again; so for `settle` more frames the element is scrolled back
 * whenever its top moved, until the reader scrolls, types or clicks.
 *
 * @param {string} id The element id.
 * @param {object} options The document and frame scheduler to use.
 * @param {Document} options.doc The document to look in.
 * @param {(callback: () => void) => void} options.nextFrame Schedules a callback for the next frame.
 * @param {number} options.frames How many frames to look before giving up.
 * @param {number} options.settle How many frames to keep the element in place after it is found.
 * @return {void}
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/admin-settings/spec.md#requirement-an-older-section-link-opens-the-tab-that-holds-the-section
 */
export function scrollToWhenDrawn(id, {
	doc = globalThis.document,
	nextFrame = (cb) => globalThis.window.requestAnimationFrame(cb),
	frames = 120,
	settle = 180,
} = {}) {
	if (!id || !doc) {
		return
	}
	let readerMoved = false
	const stop = () => {
		readerMoved = true
	}
	const events = ['wheel', 'touchstart', 'keydown', 'mousedown']
	const hold = (element, target, left) => {
		if (readerMoved || left <= 0) {
			events.forEach((name) => doc.removeEventListener?.(name, stop))
			return
		}
		const now = element.getBoundingClientRect?.().top ?? target
		if (Math.abs(now - target) > 2) {
			element.scrollIntoView({ block: 'start' })
		}
		nextFrame(() => hold(element, target, left - 1))
	}
	const look = (left) => {
		const element = doc.getElementById(id)
		if (element) {
			element.scrollIntoView({ block: 'start' })
			if (settle > 0) {
				events.forEach((name) => doc.addEventListener?.(name, stop, { passive: true, once: true }))
				const target = element.getBoundingClientRect?.().top ?? 0
				nextFrame(() => hold(element, target, settle))
			}
			return
		}
		if (left > 0) {
			nextFrame(() => look(left - 1))
		}
	}
	look(frames)
}
