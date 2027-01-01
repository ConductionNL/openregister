/*!
 * @license EUPL-1.2
 * @copyright 2027 Conduction B.V.
 *
 * #21762: /reports is the shared `type: "reports"` page, drawing one card per
 * dashboard of the `reports` register. The card mapping is checked against the
 * dashboard schema the report bundle ships, so a renamed property fails here
 * instead of rendering empty cards.
 */

const fs = require('fs')
const path = require('path')
const bundle = require('../lib/Resources/RapportageSchemas/report-bundle.json')
const manifest = require('./manifest.json')

describe('reports page (#21762)', () => {
	const page = manifest.pages.find((p) => p.id === 'reports')
	const source = page.config.cardSource
	const dashboard = bundle.components.schemas.dashboard

	it('is the shared reports page at /reports, not a custom view', () => {
		expect(page.route).toBe('/reports')
		expect(page.type).toBe('reports')
		expect(page.component).toBeUndefined()
		expect(fs.existsSync(path.join(__dirname, 'views/reports/ReportsIndex.vue'))).toBe(false)
	})

	it('reads the dashboard objects of the reports register', () => {
		const registers = bundle.components.registers.map((r) => r.slug)
		expect(registers).toContain('reports')
		expect(dashboard.slug).toBe('dashboard')
		expect(source.url).toMatch(/^\/apps\/openregister\/api\/objects\/reports\/dashboard(\?|$)/)
		expect(source.responsePath).toBe('results')
	})

	it('maps every card field to a property the dashboard schema declares', () => {
		for (const property of Object.values(source.fields)) {
			expect(Object.keys(dashboard.properties)).toContain(property)
		}
		expect(source.fields).toEqual({
			label: 'titel',
			description: 'beschrijving',
			category: 'category',
			meta: 'widgets',
		})
	})

	it('words the widget count and opens the dashboard on /reports/:id', () => {
		expect(dashboard.properties.widgets.type).toBe('array')
		expect(source.countLabel).toBe('Widgets: {count}')
		const target = manifest.pages.find((p) => p.id === source.route)
		expect(target).toBeDefined()
		expect(target.route).toBe('/reports/:id')
	})

	it('labels exactly the categories the dashboard schema allows', () => {
		expect(Object.keys(page.config.categories).sort()).toEqual(
			[...dashboard.properties.category.enum].sort(),
		)
	})

	it('tells an empty register to import the report bundle', () => {
		expect(page.config.emptyLabel).toMatch(/report-bundle\.json/)
	})
})
