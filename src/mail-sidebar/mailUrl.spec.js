/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * isMessageView: whether a Mail URL shows an open message.
 *
 * @spec exclude Unit test of the client-side Mail URL reader.
 */

import { isMessageView, parseMailUrl } from './mailUrl.js'

describe('isMessageView', () => {
	it.each([
		[
			{
				hash: '',
				href: 'https://nc.test/index.php/apps/mail/box/2/thread/42',
			},
			true,
		],
		[
			{
				hash: '',
				href: 'https://nc.test/index.php/apps/mail/box/priority/thread/6',
			},
			true,
		],
		[
			{
				hash: '#/accounts/1/folders/INBOX/messages/5',
				href: 'https://nc.test/index.php/apps/mail/#/accounts/1/folders/INBOX/messages/5',
			},
			true,
		],
		[{ hash: '', href: 'https://nc.test/index.php/apps/mail/box/2' }, false],
		[{ hash: '', href: 'https://nc.test/index.php/apps/mail/' }, false],
		[
			{
				hash: '#/accounts/1/folders/INBOX',
				href: 'https://nc.test/index.php/apps/mail/#/accounts/1/folders/INBOX',
			},
			false,
		],
	])('%j -> %s', (location, expected) => {
		expect(isMessageView(location)).toBe(expected)
	})

	it('reads the hash before the path, as the sidebar observer does', () => {
		expect(
			isMessageView({
				hash: '#/accounts/1/folders/INBOX',
				href: 'https://nc.test/index.php/apps/mail/box/2/thread/42#/accounts/1/folders/INBOX',
			}),
		).toBe(false)
	})

	it('is what useMailObserver re-exports', async () => {
		const observer = await import('./composables/useMailObserver.js')
		expect(observer.parseMailUrl).toBe(parseMailUrl)
	})
})
