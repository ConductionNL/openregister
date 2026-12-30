/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { h } from 'vue'
import { mountTabApp } from './tabApp.js'

const Tab = {
	props: { fileId: { type: Number, default: 0 } },
	render() {
		return h('p', { class: 'tab' }, 'file ' + this.fileId)
	},
}

function setup() {
	const el = document.createElement('div')
	document.body.appendChild(el)
	el.props = { fileId: 1 }
	return el
}

function options(el, extra = {}) {
	return {
		el,
		appKey: 'app',
		propsKey: 'props',
		load: async () => Tab,
		isCurrent: () => true,
		...extra,
	}
}

describe('mountTabApp', () => {
	afterEach(() => {
		document.body.innerHTML = ''
	})

	it('renders the loaded component with the props kept on the element', async () => {
		const el = setup()
		await mountTabApp(options(el))
		expect(el.textContent).toBe('file 1')
		expect(el.app).toBeDefined()
	})

	it('shows a fileId written to the kept props after the mount', async () => {
		const el = setup()
		await mountTabApp(options(el))
		el.props.fileId = 7
		await Promise.resolve()
		await new Promise((resolve) => setTimeout(resolve, 0))
		expect(el.textContent).toBe('file 7')
	})

	it('mounts nothing when the tab went away while the component loaded', async () => {
		const el = setup()
		await mountTabApp(options(el, { isCurrent: () => false }))
		expect(el.app).toBeUndefined()
		expect(el.textContent).toBe('')
	})

	it('unmounts the earlier app before it mounts a new one on the same element', async () => {
		const el = setup()
		await mountTabApp(options(el))
		const first = el.app
		const unmount = jest.spyOn(first, 'unmount')
		await mountTabApp(options(el))
		expect(unmount).toHaveBeenCalledTimes(1)
		expect(el.app).not.toBe(first)
	})

	it('gives the mounted component the l10n helpers t and n', async () => {
		const el = setup()
		const Probe = {
			render() {
				return h('i', typeof this.t + '/' + typeof this.n)
			},
		}
		await mountTabApp(options(el, { load: async () => Probe }))
		expect(el.textContent).toBe('function/function')
	})
})
