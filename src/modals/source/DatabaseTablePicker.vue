<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
  - SPDX-License-Identifier: EUPL-1.2
-->
<template>
	<fieldset class="databaseTablePicker" data-testid="database-table-picker">
		<legend>{{ t('openregister', 'Tables') }}</legend>
		<p class="databaseTablePicker__hint">
			{{
				t(
					'openregister',
					'Pick the tables and views to include. With none picked, every table and view is included.',
				)
			}}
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
					<small v-if="name.isView" class="databaseTablePicker__kind">{{
						t('openregister', 'View')
					}}</small>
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
 * @param {unknown} value A list from the endpoint, or anything else.
 * @return {Array} The list, or an empty one.
 */
const listOf = (value) => (Array.isArray(value) ? value : [])

/**
 * Read a saved source's table and view names.
 *
 * @param {string|number} sourceId The saved source's id.
 * @return {Promise<{ok: boolean, body: object}>} Whether the read succeeded, and the JSON answer.
 */
export async function fetchTables(sourceId) {
	const response = await fetch(
		generateUrl(`/apps/openregister/api/v1/sources/${sourceId}/tables`),
		{ headers: { requesttoken: window.OC?.requestToken || '' } },
	)
	return { ok: response.ok, body: await response.json() }
}

/**
 * The tables and views of a saved database source, to pick which ones become
 * schemas of its virtual register. The pick is stored as `authConfig.tables`;
 * an empty pick introspects every table and view.
 *
 * @spec openspec/specs/dbal-virtual-registers/spec.md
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
				const { ok, body } = await fetchTables(this.sourceId)
				if (ok) this.show(body)
				else
					this.error =
						body?.error || t('openregister', 'The action failed')
			} catch {
				this.error = t('openregister', 'The action failed')
			} finally {
				this.loading = false
			}
		},

		/**
		 * Show the names a successful read returned and take over the pick the
		 * source already holds when nothing is picked yet.
		 *
		 * @param {object} body The endpoint's answer: tables, views and chosen.
		 * @return {void}
		 */
		show(body) {
			this.tables = listOf(body.tables)
			this.views = listOf(body.views)
			this.loaded = true
			if (this.modelValue.length === 0 && listOf(body.chosen).length > 0) {
				this.$emit('update:modelValue', body.chosen)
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
