/**
 * The register's `configuration.filesShare` setting as the edit form reads and writes it.
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-a-registers-files-can-be-shared-into-files-without-widening-access
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

/**
 * Read a stored setting into a group and a permission.
 *
 * @param {object|null} setting The stored `filesShare` value
 * @return {{group: string, permission: string}} Empty group when off
 */
export function filesShareOf(setting) {
	if (!setting || typeof setting !== 'object')
		return { group: '', permission: 'read' }
	const group = typeof setting.group === 'string' ? setting.group.trim() : ''
	const permission = setting.permission === 'edit' ? 'edit' : 'read'
	return { group, permission }
}

/**
 * The value to store: null switches the share off.
 *
 * @param {string} group The group id
 * @param {boolean} canEdit Whether group members may edit the files
 * @return {{group: string, permission: string}|null} The setting
 */
export function filesShareSetting(group, canEdit) {
	const trimmed = (group || '').trim()
	if (trimmed === '') return null
	return { group: trimmed, permission: canEdit ? 'edit' : 'read' }
}

/**
 * A register configuration with the setting replaced.
 *
 * @param {object|null} configuration The register's configuration
 * @param {object|null} setting The new setting, null for off
 * @return {object} The new configuration
 */
export function withFilesShare(configuration, setting) {
	const next = {
		...(configuration
		&& typeof configuration === 'object'
		&& !Array.isArray(configuration)
			? configuration
			: {}),
	}
	if (setting === null) {
		delete next.filesShare
	} else {
		next.filesShare = setting
	}
	return next
}
