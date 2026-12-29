/**
 * Pages the shared page types already draw are manifest config, not custom
 * components (story ConductionNL/openregister#21664).
 *
 * A converted page keeps its route, so a menu entry or a bookmark still lands
 * on it; its old component is gone from the registry, so nothing can mount it
 * by mistake.
 *
 * @spec openspec/changes/declarative-pages/specs/openregister-app-manifest/spec.md#requirement-pages-the-shared-page-types-express-are-declared-not-custom
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import fs from 'fs'
import path from 'path'

const ROOT = path.resolve(__dirname, '..', '..')
const read = (...parts) => fs.readFileSync(path.join(ROOT, ...parts), 'utf8')
const manifest = JSON.parse(read('src', 'manifest.json'))
const registrySource = read('src', 'registry.js')

const pageById = (id) => manifest.pages.find((p) => p.id === id)

describe('the features and roadmap page', () => {
	const page = pageById('features-roadmap')

	it('is a roadmap page on the same route', () => {
		expect(page).toBeDefined()
		expect(page.type).toBe('roadmap')
		expect(page.route).toBe('/features-roadmap')
		expect(page.component).toBeUndefined()
	})

	it('points the roadmap at OpenRegister\'s own repository', () => {
		expect(page.config.repo).toBe('ConductionNL/openregister')
	})

	it('is still reachable from the menu', () => {
		const flat = []
		const walk = (items) => (items || []).forEach((item) => {
			flat.push(item)
			walk(item.children)
		})
		walk(manifest.menu)
		expect(flat.some((item) => item.route === 'features-roadmap')).toBe(true)
	})

	it('no longer registers the old wrapper component', () => {
		expect(registrySource).not.toContain('FeaturesRoadmapIndex')
		expect(fs.existsSync(path.join(ROOT, 'src', 'views', 'roadmap', 'FeaturesRoadmapIndex.vue'))).toBe(false)
	})
})

describe('the scoped app passwords of the old account page', () => {
	const userSettings = read('src', 'views', 'settings', 'UserSettings.vue')

	it('are a section of the user settings dialog', () => {
		expect(userSettings).toContain('<NcAppSettingsSection id="scoped-app-passwords" :name="t(\'openregister\', \'Scoped app passwords\')">')
		expect(userSettings).toContain('<TokensSection />')
	})

	it('no longer have a page of their own', () => {
		expect(pageById('myAccount')).toBeUndefined()
		expect(manifest.pages.some((p) => p.route === '/mijn-account')).toBe(false)
		expect(registrySource).not.toContain('MyAccount')
	})
})

describe('the merge operations page', () => {
	const page = pageById('mergeOperations')

	it('is an index over the merge-operation register on the same route', () => {
		expect(page.type).toBe('index')
		expect(page.route).toBe('/mergeOperations')
		expect(page.component).toBeUndefined()
		expect(page.config.register).toBe('merge-operation')
		expect(page.config.schema).toBe('mergeOperation')
	})

	it('offers no create, edit, copy or delete on the audit list', () => {
		expect(page.config.showAdd).toBe(false)
		expect(page.config.showEditAction).toBe(false)
		expect(page.config.showCopyAction).toBe(false)
		expect(page.config.showDeleteAction).toBe(false)
	})

	it('reverses a still reversible merge through the merge engine, after a confirmation', () => {
		const reverse = page.config.actions.find((a) => a.id === 'reverse')
		expect(reverse.type).toBe('api-call')
		expect(reverse.method).toBe('POST')
		expect(reverse.url).toBe('/apps/openregister/api/v1/objects/merge/@objectId/reverse')
		expect(reverse.confirm).toBe(true)
		expect(reverse.visibleWhen).toEqual({ field: 'reversible', op: 'eq', value: true })
	})

	it('no longer registers the old component', () => {
		expect(registrySource).not.toContain('MergeOperationsIndex')
	})
})
