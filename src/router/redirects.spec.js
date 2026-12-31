import { integrationsToObjectDetail, redirectRoutes } from './redirects.js'

describe('redirect routes', () => {
	it('sends an old integrations link to the same record on the object detail page', () => {
		const target = integrationsToObjectDetail({
			params: { register: '3', schema: '7', objectId: 'abc-123' },
		})

		expect(target).toEqual({
			name: 'objectDetail',
			params: { register: '3', schema: '7', id: 'abc-123' },
		})
	})

	it('declares the old integrations path once, with that redirect', () => {
		expect(redirectRoutes).toHaveLength(1)
		expect(redirectRoutes[0].path).toBe(
			'/integrations/:register/:schema/:objectId',
		)
		expect(redirectRoutes[0].redirect).toBe(integrationsToObjectDetail)
	})
})
