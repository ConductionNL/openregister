/**
 * delegations-screen (#17195): the delegations page reads the three lists from
 * GET /api/delegations and answers or revokes through the delegation routes.
 */
const fs = require('fs')
const path = require('path')
const fragment = require('./manifest.d/delegations-page.json')

const routes = fs.readFileSync(path.join(__dirname, '..', 'appinfo', 'routes.php'), 'utf8')
const page = fragment.pages.find((p) => p.id === 'delegations')
const widgets = Object.fromEntries(page.config.widgets.map((w) => [w.id, w]))

describe('delegations page', () => {
	it('is reachable from the menu', () => {
		expect(fragment.menu.map((m) => m.route)).toContain('delegations')
		expect(page.route).toBe('/delegations')
	})

	it('reads the three lists the controller returns', () => {
		const paths = page.config.widgets.map((w) => w.content.endpointSource.responsePath)
		expect(paths).toEqual(['awaitingMyAnswer', 'overMe', 'heldByMe'])
		for (const w of page.config.widgets) {
			expect(w.content.endpointSource.url).toBe('/apps/openregister/api/delegations')
			expect(w.content.rowIdField).toBe('uuid')
		}
		expect(routes).toContain("'/api/delegations', 'verb' => 'GET'")
	})

	it('answers a request with Allow and Deny through the answer route', () => {
		const actions = widgets['delegations-awaiting'].content.rowActions
		expect(actions.map((a) => a.label)).toEqual(['Allow', 'Deny'])
		expect(actions[0].endpoint).toBe('/apps/openregister/api/delegations/{uuid}/answer?allow=1')
		expect(actions[1].endpoint).toBe('/apps/openregister/api/delegations/{uuid}/answer?allow=0')
		expect(routes).toContain("'/api/delegations/{uuid}/answer', 'verb' => 'POST'")
	})

	it('revokes a grant only after a confirmation dialog, and only an active one', () => {
		const [revoke] = widgets['delegations-over-me'].content.rowActions
		expect(revoke.type).toBe('open-modal')
		expect(revoke.target).toBe('CnActionDialog')
		expect(revoke.visibleWhen).toEqual({ field: 'status', value: 'granted' })
		expect(revoke.props.config.confirm.request).toEqual({
			method: 'POST',
			url: '/apps/openregister/api/delegations/@objectId/revoke',
		})
		expect(routes).toContain("'/api/delegations/{uuid}/revoke', 'verb' => 'POST'")
	})
})
