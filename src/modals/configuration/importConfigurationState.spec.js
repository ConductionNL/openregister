/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import {
	discoverTabState,
	importDialogState,
	repositoryTabState,
	syncSettings,
	tokenAvailability,
	urlAndUploadTabState,
} from './importConfigurationState.js'

describe('importConfigurationState', () => {
	it('starts the dialog idle on its first tab', () => {
		expect(importDialogState()).toEqual({
			activeTab: 0,
			loading: false,
			success: false,
			successMessage: '',
			error: null,
		})
	})

	it('starts without a saved token and without a refusal reason', () => {
		expect(tokenAvailability()).toEqual({
			hasGithubToken: false,
			hasGitlabToken: false,
			githubTokenRefusal: '',
			gitlabTokenRefusal: '',
		})
	})

	it('starts discovery on GitHub with no search made', () => {
		expect(discoverTabState()).toMatchObject({
			searchSource: 'github',
			searchResults: [],
			hasSearched: false,
			searchError: null,
		})
	})

	it('starts the repository tab on GitHub with nothing chosen', () => {
		expect(repositoryTabState()).toMatchObject({
			repoSource: 'GitHub',
			branches: [],
			configFiles: [],
			selectedBranch: null,
			selectedFile: null,
		})
	})

	it('starts the URL and upload tab empty', () => {
		expect(urlAndUploadTabState()).toEqual({
			importUrl: '',
			urlError: null,
			selectedUploadFile: null,
			isDragging: false,
			fileError: null,
		})
	})

	it('starts with the daily sync switched on', () => {
		expect(syncSettings()).toEqual({ syncEnabled: true, syncInterval: 24 })
	})

	it.each([
		['discoverTabState', discoverTabState, 'searchResults'],
		['repositoryTabState', repositoryTabState, 'branches'],
	])('%s hands every dialog its own lists', (name, factory, key) => {
		const first = factory()
		first[key].push('x')
		expect(factory()[key]).toEqual([])
	})
})
