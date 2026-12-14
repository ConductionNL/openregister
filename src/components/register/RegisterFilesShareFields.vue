<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
  - SPDX-License-Identifier: EUPL-1.2
-->
<template>
	<div class="registerFilesShare">
		<NcTextField
			:label="t('openregister', 'Show files in Files for group')"
			:modelValue="group"
			:helperText="
				t(
					'openregister',
					'Only while every schema already lets this group read every object. Leave empty to stop sharing.',
				)
			"
			@update:modelValue="(v) => emitSetting(v, canEdit)" />
		<NcCheckboxRadioSwitch
			type="switch"
			:modelValue="canEdit"
			:disabled="group === ''"
			@update:modelValue="(v) => emitSetting(group, v)">
			{{ t('openregister', 'Group members can edit the files') }}
		</NcCheckboxRadioSwitch>
	</div>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import { NcCheckboxRadioSwitch, NcTextField } from '@nextcloud/vue'
import {
	filesShareOf,
	filesShareSetting,
} from '../../services/registerFilesShare.js'

/**
 * The register's opt-in share into the Files app: a group and whether it may edit.
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-a-registers-files-can-be-shared-into-files-without-widening-access
 */
export default {
	name: 'RegisterFilesShareFields',
	components: { NcCheckboxRadioSwitch, NcTextField },
	props: {
		/** The register's `configuration.filesShare` value, or null when off. */
		value: { type: Object, default: null },
	},

	emits: ['input'],

	computed: {
		/**
		 * @spec exclude reads the group of the setting, UI plumbing
		 * @return {string} The group id, empty when off
		 */
		group() {
			return filesShareOf(this.value).group
		},

		/**
		 * @spec exclude reads the permission of the setting, UI plumbing
		 * @return {boolean} Whether members may edit
		 */
		canEdit() {
			return filesShareOf(this.value).permission === 'edit'
		},
	},

	methods: {
		t,

		/**
		 * @spec exclude emits the new setting, UI plumbing
		 * @param {string} group The group id
		 * @param {boolean} canEdit Whether members may edit
		 */
		emitSetting(group, canEdit) {
			this.$emit('input', filesShareSetting(group, canEdit))
		},
	},
}
</script>

<style scoped>
.registerFilesShare {
	display: flex;
	flex-direction: column;
	gap: 4px;
}
</style>
