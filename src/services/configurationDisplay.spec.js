/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The configuration labels and the version check: what a source type and a
 * sync state say, and what the user is told after a version check.
 *
 * @spec exclude Unit test of client-side display helpers for configurations.
 */

import axios from '@nextcloud/axios'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { configurationStore } from '../store/store.js'
import {
	checkConfigurationVersion,
	sourceTypeLabel,
	syncStatusText,
} from './configurationDisplay.js'

jest.mock('@nextcloud/axios', () => ({
	__esModule: true,
	default: { post: jest.fn() },
}))
jest.mock('@nextcloud/dialogs', () => ({
	showError: jest.fn(),
	showSuccess: jest.fn(),
}))
jest.mock('@nextcloud/l10n', () => ({
	translate: (app, text, vars = {}) =>
		text.replace(/{(\w+)}/g, (m, key) => (key in vars ? vars[key] : m)),
}))
jest.mock('@nextcloud/router', () => ({
	generateUrl: (path) => '/index.php' + path,
}))
jest.mock('../store/store.js', () => ({
	configurationStore: { refreshConfigurationList: jest.fn() },
}))

const HOUR = 3600000

beforeEach(() => {
	jest.clearAllMocks()
})

describe('sourceTypeLabel', () => {
	it('names the four source types and calls any other one Unknown', () => {
		expect(sourceTypeLabel('local')).toBe('Local')
		expect(sourceTypeLabel('github')).toBe('GitHub')
		expect(sourceTypeLabel('gitlab')).toBe('GitLab')
		expect(sourceTypeLabel('url')).toBe('URL')
		expect(sourceTypeLabel('ftp')).toBe('Unknown')
		expect(sourceTypeLabel(undefined)).toBe('Unknown')
	})
})

describe('syncStatusText', () => {
	const ago = (ms) => new Date(Date.now() - ms).toISOString()

	it('says how long ago a successful sync was: just now, in hours, in days', () => {
		const ok = (lastSyncDate) =>
			syncStatusText({ syncStatus: 'success', lastSyncDate })

		expect(ok(ago(5 * 60000))).toBe('Synced just now')
		expect(ok(ago(3 * HOUR + 60000))).toBe('Synced 3h ago')
		expect(ok(ago(23 * HOUR + 60000))).toBe('Synced 23h ago')
		expect(ok(ago(24 * HOUR + 60000))).toBe('Synced 1d ago')
		expect(ok(ago(50 * HOUR))).toBe('Synced 2d ago')
	})

	it('words a failed and a pending sync', () => {
		expect(syncStatusText({ syncStatus: 'failed' })).toBe('Sync failed')
		expect(syncStatusText({ syncStatus: 'pending' })).toBe('Sync pending')
	})

	it('says never synced without a state, and for a success without a date', () => {
		expect(syncStatusText({})).toBe('Never synced')
		expect(syncStatusText({ syncStatus: 'success' })).toBe('Never synced')
		expect(syncStatusText({ syncStatus: 'other' })).toBe('Never synced')
	})
})

describe('checkConfigurationVersion', () => {
	it('posts the check to the configuration and reports an up-to-date one', async () => {
		axios.post.mockResolvedValue({ data: { hasUpdate: false } })

		await checkConfigurationVersion({ id: 12 })

		expect(axios.post).toHaveBeenCalledWith(
			'/index.php/apps/openregister/api/v1/configurations/12/check-version',
		)
		expect(showSuccess).toHaveBeenCalledWith('Configuration is up to date')
		expect(configurationStore.refreshConfigurationList).toHaveBeenCalledTimes(1)
		expect(showError).not.toHaveBeenCalled()
	})

	it('names both versions when an update is available', async () => {
		axios.post.mockResolvedValue({
			data: { hasUpdate: true, localVersion: '1.0.0', remoteVersion: '1.2.0' },
		})

		await checkConfigurationVersion({ id: 12 })

		expect(showSuccess).toHaveBeenCalledWith('Update available: 1.0.0 → 1.2.0')
		expect(configurationStore.refreshConfigurationList).toHaveBeenCalledTimes(1)
	})

	it('shows the server error when the check fails and refreshes nothing', async () => {
		axios.post.mockRejectedValue({
			message: 'Request failed',
			response: { data: { error: 'Remote unreachable' } },
		})

		await checkConfigurationVersion({ id: 12 })

		expect(showError).toHaveBeenCalledWith(
			'Failed to check version: Remote unreachable',
		)
		expect(showSuccess).not.toHaveBeenCalled()
		expect(configurationStore.refreshConfigurationList).not.toHaveBeenCalled()
	})

	it('falls back to the failure message when the server gave none', async () => {
		axios.post.mockRejectedValue(new Error('Network Error'))

		await checkConfigurationVersion({ id: 12 })

		expect(showError).toHaveBeenCalledWith(
			'Failed to check version: Network Error',
		)
	})
})
