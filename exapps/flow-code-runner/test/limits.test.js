/**
 * The limits of one run on their own: defaults, the ceiling and the smallest heap.
 *
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */
import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { ceilingFrom, DEFAULTS, limitsOf, MIN_MEMORY_MB } from '../lib/limits.js'

const CEILING = { timeoutMs: 30000, memoryMb: 256 }

describe('limitsOf', () => {
	it('takes the defaults when the request names no limit', () => {
		assert.deepEqual(limitsOf(undefined, CEILING), { ...DEFAULTS, egress: [] })
		assert.deepEqual(limitsOf('nonsense', CEILING), { ...DEFAULTS, egress: [] })
	})

	it('keeps what is asked within the ceiling and raises a tiny heap to the minimum', () => {
		const limits = limitsOf({ timeoutMs: 30000, memoryMb: 1 }, CEILING)
		assert.equal(limits.timeoutMs, 30000)
		assert.equal(limits.memoryMb, MIN_MEMORY_MB)
	})

	it('refuses a limit above the ceiling, naming it', () => {
		assert.throws(() => limitsOf({ timeoutMs: 30001 }, CEILING), {
			name: 'RangeError',
			message: "timeoutMs 30001 is above this runner's ceiling of 30000",
		})
		assert.throws(() => limitsOf({ memoryMb: 257 }, CEILING), {
			name: 'RangeError',
			message: "memoryMb 257 is above this runner's ceiling of 256",
		})
	})

	it('refuses a limit that is not a positive whole number', () => {
		assert.throws(() => limitsOf({ timeoutMs: 1.5 }, CEILING), RangeError)
		assert.throws(() => limitsOf({ memoryMb: 0 }, CEILING), RangeError)
	})
})

describe('ceilingFrom', () => {
	it('reads the environment, with its own defaults', () => {
		assert.deepEqual(ceilingFrom({}), { timeoutMs: 30000, memoryMb: 256 })
		assert.deepEqual(
			ceilingFrom({
				RUNNER_MAX_TIMEOUT_MS: '1000',
				RUNNER_MAX_MEMORY_MB: '32',
			}),
			{ timeoutMs: 1000, memoryMb: 32 },
		)
	})
})
