/*!
 * The handoff actions of an object page (semantic-object-handoff-engine 6.2):
 * which entries the availability answer offers, and their URLs.
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import { handoffsPath, kindName, offeredHandoffs } from './objectHandoffs.js'

describe('objectHandoffs', () => {
	it('builds the availability and execute paths', () => {
		const ctx = { register: 'meldingen', schema: 'request', id: 'a b' }
		expect(handoffsPath(ctx)).toBe(
			'/apps/openregister/api/objects/meldingen/request/a%20b/handoffs',
		)
		expect(handoffsPath(ctx, 'request-to-case')).toBe(
			'/apps/openregister/api/objects/meldingen/request/a%20b/handoffs/request-to-case',
		)
	})

	it('names a kind by its fragment or last path part', () => {
		expect(kindName('https://example.org/ns#Case')).toBe('Case')
		expect(kindName('https://schema.org/Order')).toBe('Order')
		expect(kindName('Case')).toBe('Case')
		expect(kindName(null)).toBe('')
	})

	it('offers available handoffs with their provider', () => {
		expect(
			offeredHandoffs([
				{
					id: 'to-case',
					state: 'available',
					targetSemanticType: 'ns#Case',
					provider: { schema: 'case', title: 'Zaak' },
				},
			]),
		).toEqual([
			{
				id: 'to-case',
				state: 'available',
				kind: 'Case',
				provider: 'Zaak',
				disabled: false,
			},
		])
	})

	it('hides an unavailable handoff in hide mode and explains it in queue mode', () => {
		const offered = offeredHandoffs([
			{
				id: 'hidden',
				state: 'unavailable',
				whenUnavailable: 'hide',
				targetSemanticType: 'ns#Case',
			},
			{
				id: 'waits',
				state: 'unavailable',
				whenUnavailable: 'queue',
				targetSemanticType: 'ns#Order',
			},
		])
		expect(offered).toEqual([
			{
				id: 'waits',
				state: 'unavailable',
				kind: 'Order',
				provider: '',
				disabled: false,
			},
		])
	})

	it('shows a parked handoff as a disabled entry', () => {
		expect(
			offeredHandoffs([
				{
					id: 'p',
					state: 'queued',
					whenUnavailable: 'queue',
					targetSemanticType: 'ns#Order',
				},
			]),
		).toEqual([
			{
				id: 'p',
				state: 'queued',
				kind: 'Order',
				provider: '',
				disabled: true,
			},
		])
	})

	it('reads nothing from a malformed answer', () => {
		expect(offeredHandoffs(null)).toEqual([])
		expect(
			offeredHandoffs([
				null,
				{ state: 'available' },
				{ id: '', state: 'available' },
			]),
		).toEqual([])
	})
})
