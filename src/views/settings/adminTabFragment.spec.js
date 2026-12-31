import fs from 'fs'
import path from 'path'
/**
 * adminTabFragment: an older `#<section id>` link opens the tab that holds the section.
 *
 * @spec openspec/specs/admin-settings/spec.md#requirement-an-older-section-link-opens-the-tab-that-holds-the-section
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */
import {
	ADMIN_TAB_IDS,
	linkedSectionAnchor,
	moveSectionAnchorToTab,
	scrollToWhenDrawn,
	SECTION_TABS,
} from './adminTabFragment.js'

/**
 * A window stand-in whose address can be read and replaced.
 *
 * @param {string} href The starting address.
 * @return {object} The window.
 */
function windowAt(href) {
	const win = {
		location: { href, hash: new URL(href).hash },
		history: {
			state: { kept: true },
			replaceState: jest.fn((state, title, next) => {
				win.location.href = next
				win.location.hash = new URL(next).hash
			}),
		},
	}
	return win
}

const PAGE = 'https://nc.example/index.php/settings/admin/openregister'

describe('moveSectionAnchorToTab', () => {
	it('turns a section anchor into the tab that holds it, keeping the history state', () => {
		const win = windowAt(`${PAGE}#api-tokens`)
		expect(moveSectionAnchorToTab(win)).toBe('api-tokens')
		expect(win.location.href).toBe(`${PAGE}#access`)
		expect(win.history.replaceState).toHaveBeenCalledWith(
			{ kept: true },
			'',
			`${PAGE}#access`,
		)
	})

	it('sends the connections declaration links to the Search and text tab', () => {
		for (const anchor of ['section-llm', 'section-text-extraction']) {
			const win = windowAt(`${PAGE}#${anchor}`)
			expect(moveSectionAnchorToTab(win)).toBe(anchor)
			expect(win.location.hash).toBe('#search')
		}
	})

	it('leaves an address that names a tab, nothing, or an unknown element alone', () => {
		for (const href of [
			`${PAGE}#retention`,
			PAGE,
			`${PAGE}#no-such-section`,
			`${PAGE}#constructor`,
		]) {
			const win = windowAt(href)
			expect(moveSectionAnchorToTab(win)).toBe('')
			expect(win.history.replaceState).not.toHaveBeenCalled()
		}
	})

	it('opens the tab of the section a deep link names, keeping the query', () => {
		const link = `${PAGE}?section=calendars&calendar=nl-national&sla=2%3AbusinessDays`
		const win = windowAt(link)
		expect(moveSectionAnchorToTab(win)).toBe('working-calendars')
		expect(win.location.href).toBe(`${link}#flows`)
	})

	it('lets a fragment win over the section a deep link names, and ignores an unknown section', () => {
		const tabbed = windowAt(`${PAGE}?section=calendars#access`)
		expect(moveSectionAnchorToTab(tabbed)).toBe('')
		expect(tabbed.history.replaceState).not.toHaveBeenCalled()
		const unknown = windowAt(`${PAGE}?section=nothing`)
		expect(moveSectionAnchorToTab(unknown)).toBe('')
		expect(linkedSectionAnchor('not a url')).toBe('')
	})

	it('does nothing without a window', () => {
		expect(moveSectionAnchorToTab(undefined)).toBe('')
		expect(moveSectionAnchorToTab({ location: { hash: '#api-tokens' } })).toBe(
			'',
		)
	})

	it('maps every section onto a real tab, and every mapped id is drawn by a section of that page', () => {
		const sections = path.join(__dirname, 'sections')
		const templates = fs
			.readdirSync(sections)
			.filter((file) => file.endsWith('.vue'))
			.map((file) => fs.readFileSync(path.join(sections, file), 'utf8'))
			.join('\n')
		for (const [anchor, tab] of Object.entries(SECTION_TABS)) {
			expect(ADMIN_TAB_IDS).toContain(tab)
			expect(templates).toContain(`id="${anchor}"`)
		}
	})
})

describe('scrollToWhenDrawn', () => {
	it('scrolls once the element appears in a later frame', () => {
		const element = { scrollIntoView: jest.fn() }
		const frames = []
		let drawn = false
		const doc = { getElementById: jest.fn(() => (drawn ? element : null)) }
		scrollToWhenDrawn('api-tokens', {
			doc,
			nextFrame: (cb) => frames.push(cb),
			frames: 5,
			settle: 0,
		})
		expect(element.scrollIntoView).not.toHaveBeenCalled()
		frames.shift()()
		drawn = true
		frames.shift()()
		expect(element.scrollIntoView).toHaveBeenCalledWith({ block: 'start' })
		expect(frames).toHaveLength(0)
	})

	it('gives up after the frame budget and ignores an empty id', () => {
		const frames = []
		const doc = { getElementById: jest.fn(() => null) }
		scrollToWhenDrawn('missing', {
			doc,
			nextFrame: (cb) => frames.push(cb),
			frames: 2,
		})
		while (frames.length > 0) frames.shift()()
		expect(doc.getElementById).toHaveBeenCalledTimes(3)
		scrollToWhenDrawn('', { doc, nextFrame: (cb) => frames.push(cb) })
		expect(doc.getElementById).toHaveBeenCalledTimes(3)
	})

	it('keeps the element in place while the cards above it grow, until the reader moves', () => {
		let top = 0
		const element = {
			scrollIntoView: jest.fn(() => {
				top = 0
			}),
			getBoundingClientRect: () => ({ top }),
		}
		const listeners = {}
		const doc = {
			getElementById: () => element,
			addEventListener: (name, cb) => {
				listeners[name] = cb
			},
			removeEventListener: (name) => {
				delete listeners[name]
			},
		}
		const frames = []
		scrollToWhenDrawn('section-llm', {
			doc,
			nextFrame: (cb) => frames.push(cb),
			settle: 10,
		})
		expect(element.scrollIntoView).toHaveBeenCalledTimes(1)

		top = 640 // a card above finished loading and pushed the section down
		frames.shift()()
		frames.shift()()
		expect(element.scrollIntoView).toHaveBeenCalledTimes(2)

		listeners.wheel()
		top = 300
		while (frames.length > 0) frames.shift()()
		expect(element.scrollIntoView).toHaveBeenCalledTimes(2)
		expect(listeners).toEqual({})
	})

	it("falls back to this document and the window's animation frames when the options leave them out", () => {
		const element = document.createElement('div')
		element.id = 'fallback-section'
		element.scrollIntoView = jest.fn()
		document.body.appendChild(element)
		const frame = jest
			.spyOn(window, 'requestAnimationFrame')
			.mockImplementation(() => 0)
		try {
			scrollToWhenDrawn('fallback-section', {
				doc: undefined,
				nextFrame: undefined,
			})
			expect(element.scrollIntoView).toHaveBeenCalledWith({ block: 'start' })
			expect(frame).toHaveBeenCalledTimes(1)
		} finally {
			frame.mockRestore()
			element.remove()
		}
	})

	it('does nothing for a null document, and does not hold the element when settle is 0', () => {
		const element = { scrollIntoView: jest.fn() }
		const nextFrame = jest.fn()
		scrollToWhenDrawn('x', { doc: null, nextFrame })
		expect(nextFrame).not.toHaveBeenCalled()
		scrollToWhenDrawn('x', {
			doc: { getElementById: () => element },
			nextFrame,
			settle: 0,
		})
		expect(element.scrollIntoView).toHaveBeenCalledTimes(1)
		expect(nextFrame).not.toHaveBeenCalled()
	})
})
