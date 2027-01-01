/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What the publish-to-GitHub form turns into: the target it names, the
 * default branch it offers and the text it shows after publishing.
 *
 * @spec exclude Unit test of client-side GitHub publish form helpers.
 */

import {
	defaultBranch,
	jsonOrThrow,
	publishedText,
	publishTarget,
} from './githubPublish.js'

const repositories = [{ full_name: 'acme/app' }, { full_name: 'acme/lib' }]

describe('jsonOrThrow', () => {
	it('returns the body of a successful answer', async () => {
		const response = { ok: true, json: async () => ({ a: 1 }) }

		expect(await jsonOrThrow(response, 'fallback')).toEqual({ a: 1 })
	})

	it('throws the error the server named, else the fallback', async () => {
		await expect(
			jsonOrThrow(
				{ ok: false, json: async () => ({ error: 'Bad token' }) },
				'fallback',
			),
		).rejects.toThrow('Bad token')
		await expect(
			jsonOrThrow({ ok: false, json: async () => ({}) }, 'fallback'),
		).rejects.toThrow('fallback')
	})
})

describe('defaultBranch', () => {
	it('offers main, else master, else the first branch', () => {
		const dev = { name: 'dev' }
		const master = { name: 'master' }
		const main = { name: 'main' }

		expect(defaultBranch([dev, master, main])).toBe(main)
		expect(defaultBranch([dev, master])).toBe(master)
		expect(defaultBranch([dev, { name: 'x' }])).toBe(dev)
		expect(defaultBranch([])).toBeUndefined()
	})
})

describe('publishTarget', () => {
	it('splits the selected repository into owner and repo and names the branch', () => {
		expect(
			publishTarget({
				repositories,
				selectedRepository: { value: 'acme/lib' },
				selectedBranch: { value: 'develop' },
			}),
		).toEqual({ owner: 'acme', repo: 'lib', branch: 'develop' })
	})

	it('reads a select option by its value, else by full_name or name, and a plain string as it is', () => {
		expect(
			publishTarget({
				repositories,
				selectedRepository: { full_name: 'acme/app' },
				selectedBranch: { name: 'main' },
			}),
		).toEqual({ owner: 'acme', repo: 'app', branch: 'main' })
		expect(
			publishTarget({
				repositories,
				selectedRepository: 'acme/app',
				selectedBranch: 'main',
			}),
		).toEqual({ owner: 'acme', repo: 'app', branch: 'main' })
	})

	it('refuses a form without a repository, with a repository the list lacks, or without a branch', () => {
		expect(() =>
			publishTarget({
				repositories,
				selectedRepository: null,
				selectedBranch: 'main',
			}),
		).toThrow('Repository not selected')
		expect(() =>
			publishTarget({
				repositories,
				selectedRepository: {},
				selectedBranch: 'main',
			}),
		).toThrow('Repository not selected')
		expect(() =>
			publishTarget({
				repositories,
				selectedRepository: 'other/app',
				selectedBranch: 'main',
			}),
		).toThrow('Repository not found')
		expect(() =>
			publishTarget({
				repositories,
				selectedRepository: 'acme/app',
				selectedBranch: '',
			}),
		).toThrow('Branch not selected')
	})
})

describe('publishedText', () => {
	it('names the first seven characters of the commit', () => {
		expect(publishedText('Published.', { commit_sha: 'abcdef0123456' })).toBe(
			'Published. Commit: abcdef0',
		)
	})

	it('says N/A without a commit and adds the indexing note on its own paragraph', () => {
		expect(
			publishedText('Published.', {
				indexing_note: 'Indexing takes a minute.',
			}),
		).toBe('Published. Commit: N/A\n\nIndexing takes a minute.')
	})
})
