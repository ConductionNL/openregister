<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
  - SPDX-License-Identifier: EUPL-1.2
-->
<template>
	<fieldset class="databaseTablePicker" data-testid="database-table-picker">
		<legend>{{ t('openregister', 'Tables') }}</legend>
		<p class="databaseTablePicker__hint">
			{{ t('openregister', 'Pick the tables and views to include. With none picked, every table and view is included.') }}
		</p>
		<NcButton
			v-if="!loaded"
			:disabled="loading || !sourceId"
			data-testid="database-table-picker-load"
			@click="load">
			{{ t('openregister', 'Show tables') }}
		</NcButton>
		<NcNoteCard v-if="error" type="error">
			<p>{{ error }}</p>
		</NcNoteCard>
		<ul v-if="loaded" class="databaseTablePicker__list">
			<li v-for="name in names" :key="name.name">
				<NcCheckboxRadioSwitch
					:modelValue="modelValue.includes(name.name)"
					:data-testid="`database-table-${name.name}`"
					@update:modelValue="toggle(name.name, $event)">
					{{ name.name }}
					<small v-if="name.isView" class="databaseTablePicker__kind">{{ t('openregister', 'View') }}</small>
				</NcCheckboxRadioSwitch>
			</li>
		</ul>
	</fieldset>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { NcButton, NcCheckboxRadioSwitch, NcNoteCard } from '@nextcloud/vue'

/**
 * The tables and views of a saved database source, to pick which ones become
 * schemas of its virtual register. The pick is stored as `authConfig.tables`;
 * an empty pick introspects every table and view.
 *
 * @spec openspec/changes/dbal-virtual-registers/specs/dbal-virtual-registers/spec.md
 */
export default {
	name: 'DatabaseTablePicker',

	components: { NcButton, NcCheckboxRadioSwitch, NcNoteCard },

	props: {
		/** The saved source's id; nothing can be listed before the source is saved. */
		sourceId: { type: [String, Number], default: '' },

		/** The picked table and view names. */
		modelValue: { type: Array, default: () => [] },
	},

	emits: ['update:modelValue'],

	data() {
		return { tables: [], views: [], loaded: false, loading: false, error: '' }
	},

	computed: {
		/** @return {Array<{name: string, isView: boolean}>} Tables first, then views. */
		names() {
			return [
				...this.tables.map((name) => ({ name, isView: false })),
				...this.views.map((name) => ({ name, isView: true })),
			]
		},
	},

	methods: {
		t,

		/**
		 * Read the source's table and view names.
		 *
		 * @return {Promise<void>} Resolves when read.
		 */
		async load() {
			this.loading = true
			this.error = ''
			try {
				const response = await fetch(
					generateUrl(`/apps/openregister/api/v1/sources/${this.sourceId}/tables`),
					{ headers: { requesttoken: window.OC?.requestToken || '' } },
				)
				const body = await response.json()
				if (!response.ok) {
					this.error = body?.error || t('openregister', 'The action failed')
					return
				}
				this.tables = Array.isArray(body.tables) ? body.tables : []
				this.views = Array.isArray(body.views) ? body.views : []
				this.loaded = true
				if (this.modelValue.length === 0 && Array.isArray(body.chosen) && body.chosen.length > 0) {
					this.$emit('update:modelValue', body.chosen)
				}
			} catch {
				this.error = t('openregister', 'The action failed')
			} finally {
				this.loading = false
			}
		},

		/**
		 * Pick or drop one name.
		 *
		 * @param {string} name The table or view.
		 * @param {boolean} on Whether it is picked.
		 * @return {void}
		 */
		toggle(name, on) {
			const rest = this.modelValue.filter((picked) => picked !== name)
			this.$emit('update:modelValue', on ? [...rest, name] : rest)
		},
	},
}
</script>

<style scoped>
.databaseTablePicker {
	margin-top: 12px;
}

.databaseTablePicker__hint,
.databaseTablePicker__kind {
	color: var(--color-text-maxcontrast);
}

.databaseTablePicker__list {
	list-style: none;
	padding: 0;
}
</style>
