/**
 * The MDM views and the quality store take server data from the API (or
 * loadState), never from a DOM data-attribute.
 *
 * @spec openspec/specs/mdm-frontend/spec.md#scenario-no-dom-attribute-data-reads
 */
import fs from 'fs'
import path from 'path'

const SRC = path.resolve(__dirname, '../..')
const DIRECTORIES = ['views/quality', 'modals/mdm']
const FILES = ['store/modules/quality.js']

const DOM_DATA_READ =
	/\.dataset\b|getAttribute\(\s*['"`]data-|querySelector[^)]*\[data-/

/**
 * Every source file of the MDM surface: the quality views, the MDM modals and
 * the quality store, without tests.
 *
 * @return {string[]} Paths relative to src/.
 */
function mdmSources() {
	const listed = DIRECTORIES.flatMap((dir) =>
		fs
			.readdirSync(path.join(SRC, dir))
			.filter(
				(name) =>
					/\.(vue|js|ts)$/.test(name) && !/\.spec\.(js|ts)$/.test(name),
			)
			.map((name) => `${dir}/${name}`),
	)
	return [...listed, ...FILES]
}

describe('MDM surface reads no server data from the DOM', () => {
	it('covers the quality views, the MDM modals and the quality store', () => {
		const sources = mdmSources()

		expect(sources).toEqual(
			expect.arrayContaining([
				'views/quality/QualityIndex.vue',
				'views/quality/GoldenRecordDetail.vue',
				'modals/mdm/MdmMergeWizardModal.vue',
				'store/modules/quality.js',
			]),
		)
	})

	it.each(mdmSources())('%s has no DOM data-attribute read', (file) => {
		const source = fs.readFileSync(path.join(SRC, file), 'utf8')

		expect(source).not.toMatch(DOM_DATA_READ)
	})

	it('recognises the read it forbids', () => {
		expect("document.getElementById('app').dataset.config").toMatch(
			DOM_DATA_READ,
		)
		expect("el.getAttribute('data-register')").toMatch(DOM_DATA_READ)
		expect("loadState('openregister', 'config')").not.toMatch(DOM_DATA_READ)
	})
})
