/*!
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 *
 * #21663: a deep link to one object is the declarative `objectDetail` page,
 * not ObjectsIndex with a route-param loader.
 */

const fs = require('fs')
const path = require('path')
const manifest = require('./manifest.json')

describe('objectDetail page (#21663)', () => {
	const page = manifest.pages.find((p) => p.id === 'objectDetail')

	it('keeps its route and name, so links that name it keep working', () => {
		expect(page).toBeDefined()
		expect(page.route).toBe('/objects/:register/:schema/:id')
	})

	it('is a detail page whose register and schema come from the route', () => {
		expect(page.type).toBe('detail')
		expect(page.component).toBeUndefined()
		expect(page.config).toEqual(expect.objectContaining({
			register: '@route.register',
			schema: '@route.schema',
			sidebar: true,
		}))
	})

	it('lists the flow runs that changed the object in its body (#22418)', () => {
		expect(page.config.bodyWidgets).toEqual([
			expect.objectContaining({ id: 'flow-runs', type: 'object-flow-runs' }),
		])
		// No section title and no app component: the library widget draws its
		// own heading, and nothing at all when no run changed the object.
		expect(page.config.bodyWidgets[0].title).toBeUndefined()
		expect(page.config.bodyWidgets[0].component).toBeUndefined()
	})

	it('leaves ObjectsIndex without a deep-link loader', () => {
		const source = fs.readFileSync(path.join(__dirname, 'views/object/ObjectsIndex.vue'), 'utf8')
		expect(source).not.toMatch(/loadFromRoute|openDeepLink|\$route\.params\.id/)
	})
})
