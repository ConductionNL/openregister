/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { formatFileSize, openFile, openFolder } from './nextcloudFiles.js'

describe('nextcloudFiles', () => {
	let open
	beforeEach(() => {
		open = jest.spyOn(window, 'open').mockImplementation(() => null)
	})
	afterEach(() => open.mockRestore())

	it('opens a folder in the Files app in a new tab, with the path encoded', () => {
		openFolder('/Open Register/a&b')
		expect(open).toHaveBeenCalledWith(
			window.location.origin
				+ '/index.php/apps/files/files?dir='
				+ encodeURIComponent('/Open Register/a&b'),
			'_blank',
		)
	})

	it('adds a missing leading slash and unescapes JSON-escaped slashes', () => {
		openFolder('Open\\/Register')
		expect(open.mock.calls[0][0]).toContain(
			'dir=' + encodeURIComponent('/Open/Register'),
		)
	})

	it('opens a file in its folder with the file id and openfile flag', () => {
		openFile({ id: 12, path: '/admin/files/Docs/report.pdf' })
		expect(open).toHaveBeenCalledWith(
			'/index.php/apps/files/files/12?dir='
				+ encodeURIComponent('/Docs')
				+ '&openfile=true',
			'_blank',
		)
	})

	it('leaves a path without the admin prefix alone', () => {
		openFile({ id: 3, path: '/Other/x.txt' })
		expect(open.mock.calls[0][0]).toContain(
			'dir=' + encodeURIComponent('/Other'),
		)
	})

	it.each([
		[0, 'n/a'],
		[10, '< 1 KB'],
		[1023, '< 1 KB'],
		[1024, '1.0 KB'],
		[1536, '1.5 KB'],
		[5 * 1024 * 1024, '5.0 MB'],
		[3 * 1024 ** 3, '3.0 GB'],
	])('formats %s bytes as %s', (bytes, label) => {
		expect(formatFileSize(bytes)).toBe(label)
	})
})
