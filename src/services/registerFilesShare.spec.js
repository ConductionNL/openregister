/**
 * @spec openspec/specs/file-actions/spec.md#requirement-a-registers-files-can-be-shared-into-files-without-widening-access
 */
import {
	filesShareOf,
	filesShareSetting,
	withFilesShare,
} from './registerFilesShare.js'

describe('registerFilesShare', () => {
	it('reads an absent or malformed setting as off', () => {
		expect(filesShareOf(null)).toEqual({ group: '', permission: 'read' })
		expect(filesShareOf('x')).toEqual({ group: '', permission: 'read' })
		expect(filesShareOf({ group: 42 })).toEqual({
			group: '',
			permission: 'read',
		})
	})

	it('reads a stored setting, unknown permissions as read', () => {
		expect(filesShareOf({ group: ' staff ', permission: 'edit' })).toEqual({
			group: 'staff',
			permission: 'edit',
		})
		expect(filesShareOf({ group: 'staff', permission: 'admin' })).toEqual({
			group: 'staff',
			permission: 'read',
		})
	})

	it('writes null for an empty group, so the share goes off', () => {
		expect(filesShareSetting('  ', true)).toBeNull()
		expect(filesShareSetting('staff', false)).toEqual({
			group: 'staff',
			permission: 'read',
		})
		expect(filesShareSetting('staff', true)).toEqual({
			group: 'staff',
			permission: 'edit',
		})
	})

	it('replaces only the filesShare key of the configuration', () => {
		const configuration = {
			magicMapping: true,
			filesShare: { group: 'old', permission: 'read' },
		}
		expect(
			withFilesShare(configuration, { group: 'staff', permission: 'edit' }),
		).toEqual({
			magicMapping: true,
			filesShare: { group: 'staff', permission: 'edit' },
		})
		expect(withFilesShare(configuration, null)).toEqual({ magicMapping: true })
		expect(configuration.filesShare.group).toBe('old')
		expect(withFilesShare([], null)).toEqual({})
	})
})
