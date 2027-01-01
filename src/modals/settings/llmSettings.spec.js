/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import {
	applyLlmSettings,
	canTest,
	CONNECTION_TESTS,
	failureText,
	FALLBACK_BACKEND,
	llmSettingsToSave,
	testConfig,
	usesOllama,
	vectorBackends,
} from './llmSettings.js'

function blankVm() {
	return {
		llmEnabled: false,
		embeddingProviderOptions: [
			{ id: 'openai' },
			{ id: 'ollama' },
			{ id: 'fireworks' },
		],
		chatProviderOptions: [
			{ id: 'openai' },
			{ id: 'ollama' },
			{ id: 'fireworks' },
		],
		fireworksEmbeddingModelOptions: [{ id: 'nomic', name: 'Nomic' }],
		fireworksChatModelOptions: [{ id: 'llama', name: 'Llama' }],
		selectedEmbeddingProvider: null,
		selectedChatProvider: null,
		openaiConfig: {
			apiKey: '',
			model: null,
			chatModel: null,
			organizationId: '',
		},
		ollamaConfig: { url: '', model: null, chatModel: null },
		fireworksConfig: {
			apiKey: '',
			embeddingModel: null,
			chatModel: null,
			baseUrl: '',
		},
		aiFeatures: [
			{ id: 'search', enabled: false },
			{ id: 'chat', enabled: true },
		],
		selectedVectorBackend: null,
		t: (app, text, vars) => text.replace('{error}', vars?.error),
	}
}

describe('applyLlmSettings', () => {
	it('fills the form from stored settings, with defaults for what is missing', () => {
		const vm = blankVm()
		applyLlmSettings(vm, {
			enabled: true,
			embeddingProvider: 'fireworks',
			chatProvider: 'ollama',
			openaiConfig: { apiKey: 'sk-1' },
			ollamaConfig: { model: 'llama3' },
			fireworksConfig: { embeddingModel: 'nomic', chatModel: 'custom-model' },
			enabledFeatures: ['search'],
		})
		expect(vm.llmEnabled).toBe(true)
		expect(vm.selectedEmbeddingProvider).toEqual({ id: 'fireworks' })
		expect(vm.selectedChatProvider).toEqual({ id: 'ollama' })
		expect(vm.openaiConfig).toEqual({
			apiKey: 'sk-1',
			model: null,
			chatModel: null,
			organizationId: '',
		})
		expect(vm.ollamaConfig).toEqual({
			url: 'http://localhost:11434',
			model: 'llama3',
			chatModel: null,
		})
		expect(vm.fireworksConfig).toEqual({
			apiKey: '',
			embeddingModel: { id: 'nomic', name: 'Nomic' },
			chatModel: 'custom-model',
			baseUrl: 'https://api.fireworks.ai/inference/v1',
		})
		expect(vm.aiFeatures.map((f) => f.enabled)).toEqual([true, false])
	})

	it('leaves the form as it is for settings that are not stored', () => {
		const vm = blankVm()
		const before = JSON.parse(JSON.stringify({ ...vm, t: undefined }))
		applyLlmSettings(vm, {})
		expect(vm.llmEnabled).toBe(false)
		expect(vm.selectedEmbeddingProvider).toBeNull()
		expect(vm.ollamaConfig).toEqual(before.ollamaConfig)
		expect(vm.aiFeatures.map((f) => f.enabled)).toEqual([false, true])
	})
})

describe('usesOllama', () => {
	it('is true only when a chosen provider is Ollama and it has a URL', () => {
		const vm = blankVm()
		vm.selectedChatProvider = { id: 'ollama' }
		expect(usesOllama(vm)).toBe(false)
		vm.ollamaConfig.url = 'http://gpu:11434'
		expect(usesOllama(vm)).toBe(true)
		vm.selectedChatProvider = { id: 'openai' }
		expect(usesOllama(vm)).toBe(false)
		vm.selectedEmbeddingProvider = { id: 'ollama' }
		expect(usesOllama(vm)).toBe(true)
	})
})

describe('failureText', () => {
	it('prefers the server error over the request message', () => {
		expect(
			failureText({
				response: { data: { error: 'Invalid key' } },
				message: 'Request failed',
			}),
		).toBe('Invalid key')
		expect(failureText({ message: 'Network Error' })).toBe('Network Error')
	})
})

describe('connection tests', () => {
	it('builds the config of the chosen provider, model objects read as their id', () => {
		const vm = blankVm()
		vm.selectedEmbeddingProvider = { id: 'fireworks' }
		vm.fireworksConfig = {
			apiKey: 'fw',
			embeddingModel: { id: 'nomic' },
			chatModel: 'llama',
			baseUrl: 'https://fw',
		}
		expect(testConfig(vm, CONNECTION_TESTS.embedding)).toEqual({
			apiKey: 'fw',
			model: 'nomic',
			baseUrl: 'https://fw',
		})
		vm.selectedChatProvider = { id: 'ollama' }
		vm.ollamaConfig = { url: 'http://o', model: 'a', chatModel: { id: 'b' } }
		expect(testConfig(vm, CONNECTION_TESTS.chat)).toEqual({
			url: 'http://o',
			model: 'b',
		})
	})

	it('builds no config without a provider or for an unknown one', () => {
		const vm = blankVm()
		expect(testConfig(vm, CONNECTION_TESTS.chat)).toEqual({})
		vm.selectedChatProvider = { id: 'toString' }
		expect(testConfig(vm, CONNECTION_TESTS.chat)).toEqual({})
	})

	it('can test only with a key or URL and a model', () => {
		const vm = blankVm()
		vm.selectedEmbeddingProvider = { id: 'openai' }
		vm.openaiConfig = { apiKey: 'sk', model: null }
		expect(canTest(vm, CONNECTION_TESTS.embedding)).toBe(false)
		vm.openaiConfig.model = { id: 'text-embedding-3' }
		expect(canTest(vm, CONNECTION_TESTS.embedding)).toBe(true)
		vm.openaiConfig.apiKey = ''
		expect(canTest(vm, CONNECTION_TESTS.embedding)).toBe(false)
	})

	it('words the outcome of each test', () => {
		const vm = blankVm()
		expect(CONNECTION_TESTS.embedding.failedText(vm, 'timeout')).toBe(
			'Embedding test failed: timeout',
		)
		expect(CONNECTION_TESTS.chat.connectedText(vm)).toBe(
			'Chat provider connection successful!',
		)
		expect(CONNECTION_TESTS.chat.url).toBe(
			'/apps/openregister/api/v1/llm/test-chat',
		)
		expect(CONNECTION_TESTS.embedding.url).toBe(
			'/apps/openregister/api/v1/vectors/test-embedding',
		)
	})
})

describe('llmSettingsToSave', () => {
	it('saves the provider ids, model ids, the backend and the enabled features', () => {
		const vm = blankVm()
		vm.selectedEmbeddingProvider = { id: 'openai' }
		vm.selectedChatProvider = { id: 'fireworks' }
		vm.openaiConfig = {
			apiKey: 'sk',
			model: { id: 'emb' },
			chatModel: 'gpt',
			organizationId: 'org',
		}
		vm.ollamaConfig = { url: 'http://o', model: null, chatModel: null }
		vm.fireworksConfig = {
			apiKey: 'fw',
			embeddingModel: null,
			chatModel: { id: 'llama' },
			baseUrl: 'https://fw',
		}
		vm.selectedVectorBackend = { id: 'database' }
		expect(llmSettingsToSave(vm)).toEqual({
			embeddingProvider: 'openai',
			chatProvider: 'fireworks',
			openaiConfig: {
				apiKey: 'sk',
				model: 'emb',
				chatModel: 'gpt',
				organizationId: 'org',
			},
			ollamaConfig: { url: 'http://o', model: null, chatModel: null },
			fireworksConfig: {
				apiKey: 'fw',
				embeddingModel: null,
				chatModel: 'llama',
				baseUrl: 'https://fw',
			},
			vectorConfig: { backend: 'database' },
			enabledFeatures: ['chat'],
		})
	})

	it('saves the PHP backend when none is chosen', () => {
		expect(llmSettingsToSave(blankVm()).vectorConfig).toEqual({ backend: 'php' })
	})
})

describe('vectorBackends', () => {
	it('always offers the PHP backend, and the database one when the server reports it', () => {
		expect(vectorBackends({ success: false }).map((b) => b.id)).toEqual(['php'])
		const backends = vectorBackends({
			success: true,
			database: {
				type: 'PostgreSQL',
				vectorSupport: true,
				performanceNote: 'HNSW index',
			},
		})
		expect(backends[1]).toEqual({
			id: 'database',
			name: 'PostgreSQL + pgvector',
			description: 'Fast database-level vector search (Recommended)',
			performance: 'fast',
			available: true,
			performanceNote: 'HNSW index',
		})
	})

	it('offers the database backend as unavailable without pgvector', () => {
		const [, db] = vectorBackends({
			success: true,
			database: { type: 'MySQL', vectorSupport: false },
		})
		expect(db).toMatchObject({
			available: false,
			performance: null,
			description: 'PostgreSQL with pgvector extension required',
		})
	})

	it('hands out a fresh PHP backend each time, and keeps a fallback', () => {
		const first = vectorBackends({})[0]
		first.name = 'changed'
		expect(vectorBackends({})[0].name).toBe('PHP Cosine Similarity')
		expect(FALLBACK_BACKEND).toMatchObject({ id: 'php', available: true })
	})
})
