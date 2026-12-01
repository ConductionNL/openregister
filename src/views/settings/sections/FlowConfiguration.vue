<!--
  Flow-engine instance policy.

  ADMINISTRATOR settings, deliberately — not personal preferences. How long run
  history is kept and whether every hop is audit-trailed are properties of the
  instance, and a per-user version of them would mean the same flow behaved
  differently depending on who happened to look at it.

  Every value here is a DEFAULT. A flow may override retention and auditing
  individually; a flow that overrides neither tracks whatever is set here,
  including later changes to it.

  SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  SPDX-License-Identifier: EUPL-1.2
-->
<template>
	<SettingsSection
		:name="t('openregister', 'Flows')"
		class="flow-settings">
		<p class="flow-settings__intro">
			{{
				t(
					'openregister',
					'Defaults for every flow on this instance. A flow can override each of these for itself; a flow that overrides none of them follows the values set here, including later changes.',
				)
			}}
		</p>

		<NcTextField
			v-model="form.retentionDays"
			type="number"
			:label="t('openregister', 'Keep run history for (days)')"
			:helperText="
				t(
					'openregister',
					'Runs and their per-step history are deleted once they exceed this age. A flow may keep less than this, or more.',
				)
			" />

		<NcCheckboxRadioSwitch v-model="form.auditEnabled" type="switch">
			{{ t('openregister', 'Write an audit-trail entry for every step') }}
		</NcCheckboxRadioSwitch>
		<p class="flow-settings__hint">
			{{
				t(
					'openregister',
					'Off by default: one entry per step per run is a lot of writes, and the run history already records what each step did. Turn this on where a compliance record of every step is required.',
				)
			}}
		</p>

		<NcNoteCard v-if="form.killSwitch" type="warning">
			{{
				t(
					'openregister',
					'The kill switch is on. No flow step will run on this instance until it is turned off.',
				)
			}}
		</NcNoteCard>

		<NcCheckboxRadioSwitch v-model="form.killSwitch" type="switch">
			{{ t('openregister', 'Kill switch — stop all flow execution now') }}
		</NcCheckboxRadioSwitch>
		<p class="flow-settings__hint">
			{{
				t(
					'openregister',
					'Stops every flow mid-run, at its next step. Use this when flows are misbehaving and disabling them one at a time is too slow.',
				)
			}}
		</p>

		<NcButton variant="primary" :disabled="saving" @click="save">
			{{
				saving
					? t('openregister', 'Saving…')
					: t('openregister', 'Save flow settings')
			}}
		</NcButton>
	</SettingsSection>
</template>

<script>
import {
	NcButton,
	NcCheckboxRadioSwitch,
	NcNoteCard,
	NcTextField,
} from '@nextcloud/vue'
import SettingsSection from '../../../components/shared/SettingsSection.vue'
import { useSettingsStore } from '../../../store/settings.js'

export default {
	name: 'FlowConfiguration',

	components: {
		SettingsSection,
		NcButton,
		NcCheckboxRadioSwitch,
		NcNoteCard,
		NcTextField,
	},

	setup() {
		return { settingsStore: useSettingsStore() }
	},

	data() {
		return {
			// A local copy, so an unsaved edit does not change engine behaviour
			// the moment it is typed. The store is only written on save.
			form: {
				retentionDays: 31,
				auditEnabled: false,
				killSwitch: false,
			},
		}
	},

	computed: {
		/**
		 * @spec exclude UI plumbing — saving flag passthrough
		 * @return {boolean} Whether a save is in flight.
		 */
		saving() {
			return this.settingsStore.saving
		},
	},

	async mounted() {
		await this.settingsStore.loadFlowSettings()
		this.form = { ...this.form, ...this.settingsStore.flowOptions }
	},

	methods: {
		/**
		 * @spec openspec/changes/flow-engine-unification/specs/flow-execution-history/spec.md
		 * @return {Promise<void>}
		 */
		async save() {
			await this.settingsStore.updateFlowSettings({
				...this.form,
				retentionDays: Number(this.form.retentionDays),
			})
		},
	},
}
</script>

<style scoped>
.flow-settings__intro,
.flow-settings__hint {
	color: var(--color-text-maxcontrast);
	margin-block: 4px 12px;
}

.flow-settings__hint {
	font-size: 0.9em;
	margin-block-start: 0;
}

.flow-settings > * {
	margin-block-end: 12px;
}
</style>
