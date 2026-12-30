/*!
 * The audit page's settings view: the settings changes, each with the setting
 * it names and what changed, and an export of the same rows.
 *
 * @spec openspec/changes/archive/2026-12-05-settings-change-audit/tasks.md
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import AuditTrailIndex from './AuditTrailIndex.vue'

jest.mock('@nextcloud/dialogs', () => ({
	showError: jest.fn(),
	showSuccess: jest.fn(),
}))
jest.mock('@nextcloud/l10n', () => ({
	translate: (app, text, vars) =>
		vars ? text.replace(/{(\w+)}/g, (m, k) => (k in vars ? vars[k] : m)) : text,
	translatePlural: (app, s) => s,
}))
jest.mock('@nextcloud/vue', () => ({}))
jest.mock('@conduction/nextcloud-vue', () => ({}))
jest.mock('../../store/store.js', () => ({
	auditTrailStore: {
		auditTrailFilters: null,
		auditTrailSort: {},
		auditTrailList: [],
		auditTrailPagination: {},
		auditTrailCategory: 'settings',
		listFilters: jest.fn(),
	},
	navigationStore: { setDialog: jest.fn() },
	searchTrailStore: {},
}))
jest.mock('../../eventBus.js', () => ({
	emit: jest.fn(),
	on: jest.fn(),
	off: jest.fn(),
}))
jest.mock('../../components/shared/ActionMenu.vue', () => ({}))
jest.mock('vue-material-design-icons/Check.vue', () => ({ name: 'Check' }))
jest.mock('vue-material-design-icons/CompareHorizontal.vue', () => ({
	name: 'CompareHorizontal',
}))
jest.mock('vue-material-design-icons/ContentCopy.vue', () => ({
	name: 'ContentCopy',
}))
jest.mock('vue-material-design-icons/Delete.vue', () => ({ name: 'Delete' }))
jest.mock('vue-material-design-icons/Download.vue', () => ({}))
jest.mock('vue-material-design-icons/Eye.vue', () => ({ name: 'Eye' }))
jest.mock('vue-material-design-icons/Pencil.vue', () => ({}))
jest.mock('vue-material-design-icons/Plus.vue', () => ({}))
jest.mock('vue-material-design-icons/TextBoxOutline.vue', () => ({}))

const { methods, computed } = AuditTrailIndex

const updated = (changed) => ({ action: 'settings.updated', changed })

describe('AuditTrailIndex settings view', () => {
	it('names the app and the key of a changed setting', () => {
		expect(
			methods.settingOf(
				updated({
					app: 'myapp',
					key: 'retentionDays',
					old: '30',
					new: '90',
				}),
			),
		).toBe('myapp retentionDays')
	})

	it('shows the old and the new value', () => {
		expect(
			methods.settingDiffOf(
				updated({
					app: 'myapp',
					key: 'retentionDays',
					old: '30',
					new: '90',
				}),
			),
		).toBe('30 → 90')
	})

	it('shows a secret masked and an absent side as not set', () => {
		expect(
			methods.settingDiffOf(
				updated({
					app: 'a',
					key: 'apiKey',
					old: null,
					new: '***',
					secret: true,
				}),
			),
		).toBe('not set → ***')
	})

	it('shows a structured value as JSON', () => {
		expect(
			methods.settingDiffOf(
				updated({ app: 'a', key: 'k', old: false, new: ['x'] }),
			),
		).toBe('false → ["x"]')
	})

	it('shows an import as the app and the keys it overwrote', () => {
		const row = {
			action: 'settings.imported',
			changed: { app: 'myapp', forced: true, keysOverwritten: 4 },
		}
		expect(methods.settingOf(row)).toBe('myapp')
		expect(methods.settingDiffOf(row)).toBe('Import, keys overwritten: 4')
	})

	it('shows a dash for any other row', () => {
		const row = { action: 'update', changed: { title: 'x' } }
		expect(methods.settingOf(row)).toBe('-')
		expect(methods.settingDiffOf(row)).toBe('-')
	})

	it('lists the setting and the change as columns', () => {
		const keys = computed.tableColumns.call({}).map((column) => column.key)
		expect(keys).toEqual(['action', 'created', 'setting', 'diff', 'userName'])
	})

	it('offers the settings choice beside the other two', () => {
		const source = require('fs').readFileSync(
			require.resolve('./AuditTrailIndex.vue'),
			'utf8',
		)
		expect(source).toContain('value="settings"')
		expect(source).toContain("t('openregister', 'Settings changes')")
	})
})
