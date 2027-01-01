<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->
<template>
	<span
		class="quotaPercent"
		:class="{ 'quotaPercent--high': high }"
		data-testid="organisation-quota-percent">
		{{ label }}
	</span>
</template>

<script>
import {
	fetchMeasuredUsage,
	needsMeasuredUsage,
	quotaPercent,
} from '../../services/organisationUsage.js'

/**
 * The organisations index's `quota` cell: the highest share of a quota in
 * use, as a percentage, marked when nine tenths or more is used. Registered
 * as a cell widget, so the manifest names it as `columns[].widget`.
 *
 * Record and storage quotas only have a used amount once measured, so a row
 * with such a quota reads its measured usage itself.
 *
 * @spec openspec/changes/declarative-pages-own-gap-1/specs/openregister-app-manifest/spec.md
 */
export default {
	name: 'OrganisationQuotaCell',

	props: {
		/** The organisation row. */
		row: {
			type: Object,
			default: () => ({}),
		},

		/** Reads an organisation's measured usage; injectable for tests. */
		fetchUsage: {
			type: Function,
			default: fetchMeasuredUsage,
		},
	},

	data() {
		return { measured: null }
	},

	computed: {
		/**
		 * The row with its measured usage laid over its own.
		 *
		 * @return {object} The organisation
		 * @spec openspec/changes/declarative-pages-own-gap-1/specs/openregister-app-manifest/spec.md#requirement-the-objects-and-organisations-pages-are-declared-index-pages
		 */
		organisation() {
			return this.measured
				? { ...this.row, usage: { ...this.row?.usage, ...this.measured } }
				: this.row
		},

		/**
		 * @return {number|null} The highest share in use, in percent
		 *
		 * @spec openspec/changes/declarative-pages-own-gap-1/specs/openregister-app-manifest/spec.md#requirement-the-objects-and-organisations-pages-are-declared-index-pages
		 */
		percent() {
			return quotaPercent(this.organisation)
		},

		/**
		 * @return {string} The cell text
		 *
		 * @spec openspec/changes/declarative-pages-own-gap-1/specs/openregister-app-manifest/spec.md#requirement-the-objects-and-organisations-pages-are-declared-index-pages
		 */
		label() {
			return this.percent === null ? '-' : `${this.percent}%`
		},

		/**
		 * @return {boolean} Whether nine tenths or more is in use
		 *
		 * @spec openspec/changes/declarative-pages-own-gap-1/specs/openregister-app-manifest/spec.md#requirement-the-objects-and-organisations-pages-are-declared-index-pages
		 */
		high() {
			return this.percent !== null && this.percent >= 90
		},
	},

	watch: {
		'row.uuid': {
			immediate: true,
			/**
			 * Read the measured usage when the row needs it.
			 *
			 * @spec openspec/specs/organisation-quota/spec.md
			 */
			async handler() {
				this.measured = null
				const uuid = this.row?.uuid
				if (!uuid || !needsMeasuredUsage(this.row)) {
					return
				}
				const usage = await this.fetchUsage(uuid)
				if (this.row?.uuid === uuid) {
					this.measured = usage
				}
			},
		},
	},
}
</script>

<style scoped>
.quotaPercent {
	font-variant-numeric: tabular-nums;
}

.quotaPercent--high {
	color: var(--color-error-text, var(--color-error));
	font-weight: 600;
}
</style>
