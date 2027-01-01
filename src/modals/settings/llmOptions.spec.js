/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import * as options from './llmOptions.js'

jest.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))

const lists = Object.entries(options).filter(([, value]) => Array.isArray(value))

describe('llmOptions', () => {
	it.each(lists)(
		'%s has unique, non-empty ids and a name on every entry',
		(name, list) => {
			expect(list.length).toBeGreaterThan(0)
			const ids = list.map((entry) => entry.id)
			expect(new Set(ids).size).toBe(ids.length)
			for (const entry of list) {
				expect(entry.id).toBeTruthy()
				expect(entry.name || entry.label).toBeTruthy()
			}
		},
	)

	it('offers the same three providers for embeddings and chat', () => {
		expect(options.EMBEDDING_PROVIDERS.map((provider) => provider.id)).toEqual([
			'openai',
			'fireworks',
			'ollama',
		])
		expect(options.CHAT_PROVIDERS.map((provider) => provider.id)).toEqual([
			'openai',
			'fireworks',
			'ollama',
		])
	})

	it('states the vector size of every embedding model as a number', () => {
		for (const model of [
			...options.OPENAI_EMBEDDING_MODELS,
			...options.FIREWORKS_EMBEDDING_MODELS,
		]) {
			expect(Number(model.dimensions)).toBeGreaterThan(0)
		}
	})

	it('states a context window and a cost for every chat model', () => {
		for (const model of [
			...options.OPENAI_CHAT_MODELS,
			...options.FIREWORKS_CHAT_MODELS,
		]) {
			expect(model.contextWindow).toMatch(/^\d+K$/)
			expect(model.cost).toMatch(/^\$/)
		}
	})

	it('switches on the four core AI features and leaves translation and classification off', () => {
		const enabled = Object.fromEntries(
			options.AI_FEATURES.map((feature) => [feature.id, feature.enabled]),
		)
		expect(enabled).toEqual({
			text_generation: true,
			summarization: true,
			semantic_search: true,
			embedding: true,
			translation: false,
			classification: false,
		})
	})

	it('translates the feature labels', () => {
		expect(
			options.AI_FEATURES.find((feature) => feature.id === 'semantic_search')
				.label,
		).toBe('Semantic search')
	})
})
