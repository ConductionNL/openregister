/**
 * The licence line and the count line of the schema import wizard.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
 */
import { licenceSentence, resultLine } from './importWizardText.js'

jest.mock('@nextcloud/l10n', () => ({
	translate: (app, text, vars = {}) => text.replace(/{(\w+)}/g, (match, key) => (key in vars ? String(vars[key]) : match)),
}))

describe('licenceSentence', () => {
	it('names the preview licence and its attribution', () => {
		expect(licenceSentence({ license: { spdx: 'CC-BY-4.0', attribution: 'VNG' } }, { title: 'GEMMA' }))
			.toBe('Licensed CC-BY-4.0 by VNG. The licence and attribution are stored with the schema.')
	})

	it('falls back to the provider licence, the licence name and its holder', () => {
		expect(licenceSentence(null, { license: { name: 'EUPL', holder: 'Conduction' } }))
			.toBe('Licensed EUPL by Conduction. The licence and attribution are stored with the schema.')
	})

	it('credits the provider, then the source, when the licence names nobody', () => {
		expect(licenceSentence({ license: { spdx: 'MIT' } }, { title: 'GEMMA' })).toContain('by GEMMA.')
		expect(licenceSentence({ license: { spdx: 'MIT' } }, null)).toContain('by the source.')
	})

	it('is empty without a licence that has a name', () => {
		expect(licenceSentence(null, null)).toBe('')
		expect(licenceSentence({ license: { holder: 'X' } }, {})).toBe('')
	})
})

describe('resultLine', () => {
	it('counts what was requested, created, skipped and dropped', () => {
		expect(resultLine({ requested: 4, created: ['a', 'b'], skipped: ['c'], dropped: [] }))
			.toBe('4 requested, 2 created, 1 skipped, 0 dropped')
	})

	it('reads a missing result as all zero', () => {
		expect(resultLine(null)).toBe('0 requested, 0 created, 0 skipped, 0 dropped')
	})
})
