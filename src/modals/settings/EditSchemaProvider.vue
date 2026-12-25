<!--
  SPDX-License-Identifier: EUPL-1.2
  SPDX-FileCopyrightText: 2026 Conduction B.V.
-->
<template>
	<CnDialog
		:name="
			provider
				? t('openregister', 'Edit provider')
				: t('openregister', 'Add provider')
		"
		size="normal"
		@closing="$emit('close')">
		<div class="edit-schema-provider">
			<NcSelect
				v-model="form.kind"
				:options="kindOptions"
				:reduce="(option) => option.id"
				label="label"
				:clearable="false"
				:disabled="!editable('kind')"
				:inputLabel="t('openregister', 'Kind')" />

			<NcTextField
				v-if="!provider"
				v-model="form.id"
				:label="
					t('openregister', 'Id (lowercase letters, digits and dashes)')
				" />
			<NcTextField
				v-model="form.title"
				:disabled="!editable('title')"
				:label="t('openregister', 'Name')" />

			<template v-for="field in fields" :key="field.key">
				<NcCheckboxRadioSwitch
					v-if="field.type === 'switch'"
					v-model="form.config[field.key]"
					type="switch"
					:disabled="!editable('config')">
					{{ fieldLabel(field.key) }}
				</NcCheckboxRadioSwitch>
				<NcSelect
					v-else-if="field.type === 'select'"
					v-model="form.config[field.key]"
					:options="field.options"
					:clearable="false"
					:disabled="!editable('config')"
					:inputLabel="fieldLabel(field.key)" />
				<NcTextField
					v-else
					v-model="form.config[field.key]"
					:disabled="!editable('config')"
					:label="fieldLabel(field.key)" />
			</template>

			<NcTextField
				v-model="form.slugPrefix"
				:disabled="!editable('slugPrefix')"
				:label="t('openregister', 'Slug prefix for imported schemas')" />

			<NcSelect
				v-model="form.license.spdx"
				:options="licenceOptions"
				:taggable="true"
				:disabled="!editable('license')"
				:inputLabel="t('openregister', 'Licence')" />
			<NcTextField
				v-model="form.license.attribution"
				:disabled="!editable('license')"
				:label="t('openregister', 'Attribution')" />

			<div class="edit-schema-provider__secret">
				<p v-if="!form.replaceSecret">
					{{ t('openregister', 'A credential is stored') }}
					<NcButton variant="tertiary" @click="form.replaceSecret = true">
						{{ t('openregister', 'Replace') }}
					</NcButton>
				</p>
				<NcPasswordField
					v-else
					v-model="form.secret"
					autocomplete="new-password"
					:label="
						provider && provider.secretLabel
							? provider.secretLabel
							: t('openregister', 'Key or token (optional)')
					"
					:helperText="
						t(
							'openregister',
							'Only sent to the provider\'s own host, never to a host a schema refers to.',
						)
					" />
			</div>

			<NcTextField
				v-model="form.allowedHosts"
				:disabled="!editable('allowedHosts')"
				:label="
					t('openregister', 'Extra hosts references may be fetched from')
				"
				:helperText="
					t(
						'openregister',
						'A reference to any other host is not fetched and stays a text field.',
					)
				" />

			<p v-if="error" class="edit-schema-provider__error" role="alert">
				{{ error }}
			</p>
			<p v-if="probeResult" class="edit-schema-provider__probe" role="status">
				{{
					probeResult.reachable
						? t('openregister', 'Reachable')
						: t('openregister', 'Not reachable')
				}}
				<template v-if="probeResult.message">
					· {{ probeResult.message }}
				</template>
			</p>
		</div>

		<template #actions>
			<NcButton v-if="provider" :disabled="probing" @click="probe">
				<template #icon>
					<ConnectionTestIcon :testing="probing" :result="probeIcon" />
				</template>
				{{ t('openregister', 'Test connection') }}
			</NcButton>
			<NcButton @click="$emit('close')">
				{{ t('openregister', 'Cancel') }}
			</NcButton>
			<NcButton variant="primary" :disabled="saving || probing" @click="save">
				{{ t('openregister', 'Save') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
// The add and edit dialog of one schema provider; a preset only takes its credential.
import { CnDialog } from '@conduction/nextcloud-vue'
import {
	NcButton,
	NcCheckboxRadioSwitch,
	NcPasswordField,
	NcSelect,
	NcTextField,
} from '@nextcloud/vue'
import ConnectionTestIcon from '../../views/settings/sections/ConnectionTestIcon.vue'
import { probeProvider, storeProvider } from './schemaProviderApi.js'
import {
	bodyFromForm,
	CUSTOM_KINDS,
	fieldEditable,
	formFromProvider,
	KIND_FIELDS,
	kindLabel,
	fieldLabel as labelOf,
	LICENCES,
} from './schemaProviderForm.js'

/**
 * Add or edit a schema provider.
 *
 * A custom provider takes its kind, name, per-kind configuration (URL; or
 * repository, branch and folder; RDF format, shapes URL, label languages),
 * slug prefix, licence, extra allowed hosts and a write-only credential. A
 * preset only takes its credential: every other field is locked. A stored
 * credential is never shown; the field reads "A credential is stored" with a
 * Replace action. Emits `saved` with the stored provider and `close`.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
 */
export default {
	name: 'EditSchemaProvider',
	components: {
		CnDialog,
		ConnectionTestIcon,
		NcButton,
		NcCheckboxRadioSwitch,
		NcPasswordField,
		NcSelect,
		NcTextField,
	},

	props: {
		/** The stored provider to edit, or null to add one. */
		provider: { type: Object, default: null },
	},

	emits: ['saved', 'close'],

	data() {
		return {
			form: formFromProvider(this.provider),
			saving: false,
			probing: false,
			probeResult: null,
			error: '',
		}
	},

	computed: {
		/**
		 * The kinds the select offers; a preset shows its own kind only.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		kindOptions() {
			const kinds = this.provider?.preset ? [this.provider.kind] : CUSTOM_KINDS
			return kinds.map((id) => ({ id, label: kindLabel(id, this.t) }))
		},

		/**
		 * The configuration fields of the chosen kind.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		fields() {
			return KIND_FIELDS[this.form.kind] || []
		},

		/**
		 * SPDX ids, with the current one when it is not in the list.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		licenceOptions() {
			const current = this.form.license.spdx
			return current && !LICENCES.includes(current)
				? [...LICENCES, current]
				: [...LICENCES]
		},

		/**
		 * The icon state of the last test.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		probeIcon() {
			if (!this.probeResult) {
				return null
			}
			return this.probeResult.reachable ? 'success' : 'error'
		},
	},

	methods: {
		/**
		 * Whether a field can be changed (a preset only takes its credential).
		 *
		 * @param {string} field The field
		 * @return {boolean} Whether it is editable
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		editable(field) {
			return fieldEditable(this.provider, field)
		},

		/**
		 * The label of a configuration field.
		 *
		 * @param {string} key The field key
		 * @return {string} The label
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		fieldLabel(key) {
			return labelOf(key, this.t)
		},

		/**
		 * Store the provider and hand it to the section. The credential field
		 * empties after a save and shows "A credential is stored".
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
		 * @return {Promise<void>}
		 */
		async save() {
			this.saving = true
			this.error = ''
			try {
				const stored = await storeProvider(
					bodyFromForm(this.form, this.provider),
					this.provider,
				)
				this.afterSave(stored)
			} catch (error) {
				this.error = this.saveFailure(error)
			} finally {
				this.saving = false
			}
		},

		/**
		 * Empty the credential field, show whether one is stored, hand the provider on.
		 *
		 * @param {object} stored The provider as the server stored it
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		afterSave(stored) {
			this.form.secret = ''
			this.form.replaceSecret = !stored?.hasSecret
			this.$emit('saved', stored)
		},

		/**
		 * What to tell the admin when a save fails: the server's message, else a generic one.
		 *
		 * @param {Error} error The failed request
		 * @return {string} The message
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		saveFailure(error) {
			return (
				error?.response?.data?.message
				|| this.t('openregister', 'The provider could not be saved.')
			)
		},

		/**
		 * Test the stored provider's connection and show the answer.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
		 * @return {Promise<void>}
		 */
		async probe() {
			this.probing = true
			this.probeResult = await probeProvider(this.provider.id)
			this.probing = false
		},
	},
}
</script>

<style scoped>
.edit-schema-provider {
	display: flex;
	flex-direction: column;
	gap: 12px;
}

.edit-schema-provider__error {
	color: var(--color-error-text);
}

.edit-schema-provider__probe {
	color: var(--color-text-maxcontrast);
}
</style>
