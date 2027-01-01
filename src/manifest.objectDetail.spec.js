/*!
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 *
 * #21663: a deep link to one object is the declarative `objectDetail` page,
 * not a hand-written view with a route-param loader. #21665: the objects list
 * is an index page over the register and schema in the address.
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

	it('offers Lock on an unlocked object and Unlock on a locked one (#21665)', () => {
		const byId = Object.fromEntries(page.config.headerActions.map((a) => [a.id, a]))
		expect(byId.lock).toEqual(expect.objectContaining({
			handler: 'lockObject',
			visibleWhen: { field: '@self.locked', op: 'empty' },
		}))
		expect(byId.unlock).toEqual(expect.objectContaining({
			handler: 'unlockObject',
			visibleWhen: { field: '@self.locked', op: 'notEmpty' },
		}))
	})

	it('is the page a row of the objects index opens (#21665)', () => {
		const objects = manifest.pages.find((p) => p.id === 'objects')
		expect(objects.config.rowRoute).toBe('objectDetail')
		expect(fs.existsSync(path.join(__dirname, 'views/object/ObjectsIndex.vue'))).toBe(false)
	})
})

describe('objects page (#21665)', () => {
	const page = manifest.pages.find((p) => p.id === 'objects')

	it('is an index page whose register and schema come from the address', () => {
		expect(page.type).toBe('index')
		expect(page.component).toBeUndefined()
		expect(page.route).toBe('/objects/:register?/:schema?')
		expect(page.config).toEqual(expect.objectContaining({
			register: '@route.register',
			schema: '@route.schema',
		}))
	})

	it('offers lock on an unlocked row and unlock on a locked one', () => {
		const byId = Object.fromEntries(page.config.actions.map((a) => [a.id, a]))
		expect(byId.lock).toEqual(expect.objectContaining({
			handler: 'lockObject',
			visibleWhen: { field: '@self.locked', op: 'empty' },
		}))
		expect(byId.unlock).toEqual(expect.objectContaining({
			handler: 'unlockObject',
			visibleWhen: { field: '@self.locked', op: 'notEmpty' },
		}))
	})
})
