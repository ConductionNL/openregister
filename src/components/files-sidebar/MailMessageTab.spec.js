/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Files sidebar message tab: a collected mail, remote references held until the reader allows them.
 *
 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-content-does-not-leave-to-an-unverified-address-or-fetch-remote-references-unasked-req-ihc-004
 */

import axios from '@nextcloud/axios'
import { flushPromises, mount } from '@vue/test-utils'
import MailMessageTab, { frameDocument } from './MailMessageTab.vue'

jest.mock('@nextcloud/axios', () => ({
	__esModule: true,
	default: { get: jest.fn(), post: jest.fn() },
}))
jest.mock('@nextcloud/l10n', () => ({
	translate: (app, text) => text,
}))
jest.mock('@nextcloud/router', () => ({
	generateUrl: (path, params = {}) =>
		'/index.php' + path.replace(/{(\w+)}/g, (m, key) => params[key]),
}))
jest.mock('@nextcloud/vue', () => ({
	NcLoadingIcon: { name: 'NcLoadingIcon', render: () => null },
	NcNoteCard: { name: 'NcNoteCard', template: '<div class="note"><slot /></div>' },
	NcButton: {
		name: 'NcButton',
		props: ['disabled'],
		emits: ['click'],
		template:
			'<button class="allow" :disabled="disabled" @click="$emit(\'click\')"><slot /></button>',
	},
}))
jest.mock('../shared/TabErrorState.vue', () => ({
	name: 'TabErrorState',
	props: ['name', 'description'],
	template: '<div class="error">{{ name }}|{{ description }}</div>',
}))

/**
 * The server's answer for a message.
 *
 * @param {object} overrides Fields to change
 * @return {object} The answer
 */
function answer(overrides = {}) {
	return {
		subject: 'Nieuws van december',
		from: 'nieuws@voorbeeld.nl',
		to: 'pieter@zuiddrecht.nl',
		date: '2026-12-07T09:00:00+01:00',
		html: '<p>Nieuws</p>',
		plainText: 'Nieuws',
		remoteHeld: 1,
		remoteAllowed: false,
		...overrides,
	}
}

describe('MailMessageTab', () => {
	beforeEach(() => {
		axios.get.mockReset()
		axios.post.mockReset()
	})

	it('shows a held message behind a policy that lets nothing leave it, and offers to allow it', async () => {
		axios.get.mockResolvedValue({ data: answer() })
		const wrapper = mount(MailMessageTab, { props: { fileId: 11 } })
		await flushPromises()

		expect(axios.get).toHaveBeenCalledWith(
			'/index.php/apps/openregister/api/files/11/message',
		)
		expect(wrapper.text()).toContain('Nieuws van december')
		expect(wrapper.find('.note').exists()).toBe(true)
		const frame = wrapper.find('iframe')
		expect(frame.attributes('sandbox')).toBe(
			'allow-popups allow-popups-to-escape-sandbox',
		)
		expect(frame.attributes('srcdoc')).toContain('img-src data: cid:;')
		expect(frame.attributes('srcdoc')).not.toContain('https:')
	})

	it('allows remote content for this message when asked, and shows what the server answers', async () => {
		axios.get.mockResolvedValue({ data: answer() })
		axios.post.mockResolvedValue({
			data: answer({
				remoteAllowed: true,
				html: '<img src="https://x.example/a.png">',
			}),
		})
		const wrapper = mount(MailMessageTab, { props: { fileId: 11 } })
		await flushPromises()

		await wrapper.find('.allow').trigger('click')
		await flushPromises()

		expect(axios.post).toHaveBeenCalledWith(
			'/index.php/apps/openregister/api/files/11/message/remote-content',
		)
		expect(wrapper.find('.note').exists()).toBe(false)
		// A srcdoc frame inherits the Files page's policy, so the allowed message loads from its own route.
		const frame = wrapper.find('iframe')
		expect(frame.attributes('src')).toBe(
			'/index.php/apps/openregister/api/files/11/message/frame',
		)
		expect(frame.attributes('srcdoc')).toBeUndefined()
	})

	it('offers nothing to allow when nothing was held', async () => {
		axios.get.mockResolvedValue({ data: answer({ remoteHeld: 0 }) })
		const wrapper = mount(MailMessageTab, { props: { fileId: 11 } })
		await flushPromises()

		expect(wrapper.find('.note').exists()).toBe(false)
	})

	it('shows the plain text of a message without HTML', async () => {
		axios.get.mockResolvedValue({
			data: answer({ html: null, remoteHeld: 0, plainText: 'Alleen tekst' }),
		})
		const wrapper = mount(MailMessageTab, { props: { fileId: 11 } })
		await flushPromises()

		expect(wrapper.find('iframe').exists()).toBe(false)
		expect(wrapper.find('pre').text()).toBe('Alleen tekst')
	})

	it('shows the error the server names', async () => {
		axios.get.mockRejectedValue({
			response: { data: { error: 'File not found or access denied' } },
		})
		const wrapper = mount(MailMessageTab, { props: { fileId: 11 } })
		await flushPromises()

		expect(wrapper.find('.error').text()).toContain(
			'File not found or access denied',
		)
	})

	it('builds the frame document around the cleaned body', () => {
		const document = frameDocument('<p>x</p>', false)
		expect(document).toContain("default-src 'none'")
		expect(document).toContain('<meta name="referrer" content="no-referrer">')
		expect(document).toContain('<body><p>x</p></body>')
	})
})
