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
export const ADMIN_TAB_IDS = Object.freeze([
	'general',
	'access',
	'flows',
	'retention',
	'search',
	'notifications',
	'cache',
	'integrations',
	'monitoring',
])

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
	'schema-providers': 'integrations',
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
	const anchor = addressAnchor(win.location)
	const tab = sectionTab(anchor)
	if (tab === null) {
		return ''
	}
	const url = new URL(win.location.href)
	url.hash = '#' + tab
	win.history.replaceState(win.history.state, '', url.toString())
	return anchor
}

/**
 * The anchor an address points at: its fragment, else the section its
 * `section` query names, else ''.
 *
 * @param {Location} location The address.
 * @return {string} The anchor.
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/admin-settings/spec.md#requirement-an-older-section-link-opens-the-tab-that-holds-the-section
 */
function addressAnchor(location) {
	return (
		decodeURIComponent(String(location.hash || '').replace(/^#/, ''))
		|| linkedSectionAnchor(location.href)
	)
}

/**
 * The tab that holds the section with this anchor, or null when the anchor is
 * empty, already names a tab, or names an element no section draws.
 *
 * @param {string} anchor The anchor.
 * @return {string|null} The tab id.
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/admin-settings/spec.md#requirement-an-older-section-link-opens-the-tab-that-holds-the-section
 */
function sectionTab(anchor) {
	if (
		anchor === ''
		|| ADMIN_TAB_IDS.includes(anchor)
		|| !Object.hasOwn(SECTION_TABS, anchor)
	) {
		return null
	}
	return SECTION_TABS[anchor]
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
export function scrollToWhenDrawn(id, options = {}) {
	const { doc, nextFrame, frames, settle } = withScrollDefaults(options)
	if (!id || !doc) {
		return
	}
	lookFor({ id, doc, nextFrame, settle }, frames)
}

/**
 * The scroll options with a default for each one left undefined: this
 * document, the window's animation frames, 120 frames to look, 180 to settle.
 *
 * @param {object} options The options given.
 * @return {{doc: Document, nextFrame: (callback: () => void) => void, frames: number, settle: number}} The options to use.
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/admin-settings/spec.md#requirement-an-older-section-link-opens-the-tab-that-holds-the-section
 */
function withScrollDefaults(options) {
	const defaults = {
		doc: globalThis.document,
		nextFrame: (cb) => globalThis.window.requestAnimationFrame(cb),
		frames: 120,
		settle: 180,
	}
	return Object.fromEntries(
		Object.entries(defaults).map(([key, fallback]) => [
			key,
			options[key] === undefined ? fallback : options[key],
		]),
	)
}

/**
 * Look for the element once; found, keep it in view, else look again on the
 * next frame while `left` frames remain.
 *
 * @param {object} search What to look for and how.
 * @param {string} search.id The element id.
 * @param {Document} search.doc The document to look in.
 * @param {(callback: () => void) => void} search.nextFrame Schedules a callback for the next frame.
 * @param {number} search.settle How many frames to keep the element in place after it is found.
 * @param {number} left How many more frames to look.
 * @return {void}
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/admin-settings/spec.md#requirement-an-older-section-link-opens-the-tab-that-holds-the-section
 */
function lookFor(search, left) {
	const element = search.doc.getElementById(search.id)
	if (element) {
		keepInView(element, search)
		return
	}
	if (left > 0) {
		search.nextFrame(() => lookFor(search, left - 1))
	}
}

/** The reader's own moves that end holding a section in place. */
const READER_EVENTS = Object.freeze(['wheel', 'touchstart', 'keydown', 'mousedown'])

/**
 * Scroll a found element into view, then for `settle` frames scroll it back
 * whenever its top moved, until the reader scrolls, types or clicks.
 *
 * @param {Element} element The element.
 * @param {object} options How to hold it.
 * @param {Document} options.doc The document whose reader events end the hold.
 * @param {(callback: () => void) => void} options.nextFrame Schedules a callback for the next frame.
 * @param {number} options.settle How many frames to keep the element in place.
 * @return {void}
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/admin-settings/spec.md#requirement-an-older-section-link-opens-the-tab-that-holds-the-section
 */
function keepInView(element, { doc, nextFrame, settle }) {
	element.scrollIntoView({ block: 'start' })
	if (settle <= 0) {
		return
	}
	const reader = watchReader(doc)
	const target = element.getBoundingClientRect?.().top ?? 0
	const hold = (left) => {
		if (reader.moved || left <= 0) {
			reader.stop()
			return
		}
		scrollBackIfMoved(element, target)
		nextFrame(() => hold(left - 1))
	}
	nextFrame(() => hold(settle))
}

/**
 * Listen, once, for the reader's own moves on a document.
 *
 * @param {Document} doc The document.
 * @return {{moved: boolean, stop: () => void}} `moved` turns true on the first move; `stop` removes the listeners.
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/admin-settings/spec.md#requirement-an-older-section-link-opens-the-tab-that-holds-the-section
 */
function watchReader(doc) {
	const reader = { moved: false }
	const moved = () => {
		reader.moved = true
	}
	READER_EVENTS.forEach((name) =>
		doc.addEventListener?.(name, moved, { passive: true, once: true }),
	)
	reader.stop = () =>
		READER_EVENTS.forEach((name) => doc.removeEventListener?.(name, moved))
	return reader
}

/**
 * Scroll an element back into view when its top moved more than two pixels from `target`.
 *
 * @param {Element} element The element.
 * @param {number} target The top it was found at.
 * @return {void}
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/admin-settings/spec.md#requirement-an-older-section-link-opens-the-tab-that-holds-the-section
 */
function scrollBackIfMoved(element, target) {
	const now = element.getBoundingClientRect?.().top ?? target
	if (Math.abs(now - target) > 2) {
		element.scrollIntoView({ block: 'start' })
	}
}
