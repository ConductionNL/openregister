<!--
  The audit retention floor.

  The shortest time a domain audit row is kept. The default is ten years; a
  shorter floor is a recorded choice, so the screen asks for the reason when
  the period is lowered and the server refuses a save that carries none.

  SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  SPDX-License-Identifier: EUPL-1.2

  @spec openspec/changes/audit-retention-default-floor/specs/audit-trail-immutable/spec.md
-->
<template>
	<SettingsSection
		:name="t('openregister', 'Audit retention floor')"
		class="retention-floor-settings">
		<p class="retention-floor-settings__intro">
			{{
				t(
					'openregister',
					'The shortest time an audit entry about a record is kept. Write it as a period such as P10Y for ten years. Below ten years you give the reason.',
				)
			}}
		</p>

		<NcTextField
			v-model="period"
			:label="t('openregister', 'Retention floor')"
			:disabled="loading || saving"
			:error="periodInvalid" />

		<NcTextField
			v-if="needsReason"
			v-model="reason"
			:label="t('openregister', 'Reason for a floor below ten years')"
			:disabled="loading || saving"
			:error="reason.trim() === ''" />

		<NcButton variant="primary" :disabled="!canSave" @click="save">
			{{ saving ? t('openregister', 'Saving…') : t('openregister', 'Save') }}
		</NcButton>
	</SettingsSection>
</template>

<script>
import { NcButton, NcTextField } from '@nextcloud/vue'
import SettingsSection from '../../../components/shared/SettingsSection.vue'
import { useSettingsStore } from '../../../store/settings.js'

const DEFAULT_FLOOR = 'P10Y'
const DURATION = /^P(?:(\d+)Y)?(?:(\d+)M)?(?:(\d+)W)?(?:(\d+)D)?$/

/**
 * Length of an ISO 8601 date duration in days, a month counted as 30 days and a year as 365.
 *
 * @param {string} period The duration, such as P10Y.
 * @return {number|null} The days, or null when it is not a date duration.
 */
export function periodDays(period) {
	const match = DURATION.exec(String(period).trim())
	if (match === null || period.trim() === 'P') {
		return null
	}
	const [, years, months, weeks, days] = match.map((part) => Number(part || 0))
	return years * 365 + months * 30 + weeks * 7 + days
}

/**
 * Whether a date duration is shorter than the default floor, measured as the
 * server does: both added to 1 January 2000, so a month and a year count by
 * the calendar (P120M is ten years, P3650D is not).
 *
 * @param {string} period The duration, such as P5Y.
 * @return {boolean} True when it ends before the default floor does.
 */
export function isBelowDefault(period) {
	const end = (duration) => {
		const match = DURATION.exec(String(duration).trim())
		const [, years, months, weeks, days] = match.map((part) => Number(part || 0))
		return Date.UTC(2000 + years, months, 1 + weeks * 7 + days)
	}
	return periodDays(period) !== null && end(period) < end(DEFAULT_FLOOR)
}

export default {
	name: 'DomainRetentionFloorConfiguration',

	components: {
		SettingsSection,
		NcButton,
		NcTextField,
	},

	/**
	 * The settings store the section reads and saves through.
	 *
	 * @spec openspec/changes/audit-retention-default-floor/specs/audit-trail-immutable/spec.md
	 * @return {object} The store.
	 */
	setup() {
		return { settingsStore: useSettingsStore() }
	},

	data() {
		return {
			loading: true,
			period: DEFAULT_FLOOR,
			reason: '',
		}
	},

	computed: {
		/**
		 * @spec exclude UI plumbing, saving flag passthrough
		 * @return {boolean} Whether a save is in flight.
		 */
		saving() {
			return this.settingsStore.saving
		},

		/**
		 * @spec openspec/changes/audit-retention-default-floor/specs/audit-trail-immutable/spec.md
		 * @return {boolean} Whether the typed period is not an ISO 8601 date duration.
		 */
		periodInvalid() {
			return periodDays(this.period) === null
		},

		/**
		 * @spec openspec/changes/audit-retention-default-floor/specs/audit-trail-immutable/spec.md
		 * @return {boolean} Whether the period is below the default and so needs a reason.
		 */
		needsReason() {
			return isBelowDefault(this.period)
		},

		/**
		 * @spec openspec/changes/audit-retention-default-floor/specs/audit-trail-immutable/spec.md
		 * @return {boolean} Whether the form may be saved.
		 */
		canSave() {
			if (this.loading || this.saving || this.periodInvalid) {
				return false
			}
			return !this.needsReason || this.reason.trim() !== ''
		},
	},

	/**
	 * Show the stored floor and its reason.
	 *
	 * @spec openspec/changes/audit-retention-default-floor/specs/audit-trail-immutable/spec.md
	 * @return {Promise<void>}
	 */
	async mounted() {
		const loaded = await this.settingsStore.loadAuditSettings()
		this.period = loaded?.domainRetentionFloor || DEFAULT_FLOOR
		this.reason = loaded?.domainRetentionFloorReason || ''
		this.loading = false
	},

	methods: {
		/**
		 * Store the floor and, below the default, the reason for it.
		 *
		 * @spec openspec/changes/audit-retention-default-floor/specs/audit-trail-immutable/spec.md
		 * @return {Promise<void>}
		 */
		async save() {
			if (!this.canSave) {
				return
			}
			await this.settingsStore.updateAuditSettings(
				{
					domainRetentionFloor: this.period.trim(),
					domainRetentionFloorReason: this.needsReason
						? this.reason.trim()
						: '',
				},
				{ done: this.t('openregister', 'Audit retention floor stored') },
			)
		},
	},
}
</script>

<style scoped>
.retention-floor-settings__intro {
	color: var(--color-text-maxcontrast);
	margin-block: 4px 12px;
}

.retention-floor-settings > * {
	margin-block-end: 12px;
}
</style>
