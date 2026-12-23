<!--
SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
SPDX-License-Identifier: EUPL-1.2
-->
<template>
	<div
		:id="listId"
		class="or-connect-results"
		role="listbox"
		:aria-label="t('openregister', 'Search results')">
		<div
			v-for="(group, g) in groups"
			:key="group.schema.id"
			class="or-connect-results__group"
			role="group"
			:aria-label="group.title">
			<div class="or-connect-results__title" aria-hidden="true">
				{{ group.title }}
			</div>
			<div
				v-for="(entry, i) in group.items"
				:id="optionId(offsets[g] + i)"
				:key="entry.id"
				class="or-connect-results__option"
				:class="{
					'or-connect-results__option--active':
						offsets[g] + i === activeIndex,
				}"
				role="option"
				tabindex="-1"
				:aria-selected="offsets[g] + i === activeIndex ? 'true' : 'false'"
				@mousedown.prevent
				@mouseenter="$emit('hover', offsets[g] + i)"
				@keydown.enter.prevent="$emit('pick', entry)"
				@click="$emit('pick', entry)">
				<ObjectRow
					:kind="group.title"
					:identifier="entry.identifier"
					:name="entry.name"
					:status="entry.status"
					:handler="entry.handler"
					:term="term" />
			</div>
		</div>
		<p v-if="loading" class="or-connect-results__note">
			{{ t('openregister', 'Loading…') }}
		</p>
		<p v-else-if="empty" class="or-connect-results__note" role="status">
			{{ t('openregister', 'Nothing matches “{term}”.', { term }) }}
		</p>
	</div>
</template>

<script>
/**
 * The matches of the Koppelingen search, grouped per kind of item in the
 * order the panel offers them (the app's own kind first). One listbox; the
 * active option is named by index across the groups, so the field can point
 * `aria-activedescendant` at it.
 *
 * @spec openspec/specs/mail-sidebar/spec.md
 */
import { translate as t } from '@nextcloud/l10n'
import ObjectRow from './ObjectRow.vue'

export default {
	name: 'ConnectResults',
	components: { ObjectRow },

	props: {
		/** `[{schema, title, items: [{id, object, identifier, name, status, handler}]}]` */
		groups: { type: Array, default: () => [] },
		term: { type: String, default: '' },
		/** The option that Enter connects, by index across the groups; -1 for none. */
		activeIndex: { type: Number, default: -1 },
		loading: { type: Boolean, default: false },
		/** A finished search found nothing. */
		empty: { type: Boolean, default: false },
		/** The listbox element id, which the field's aria-controls names. */
		listId: { type: String, required: true },
	},

	emits: ['pick', 'hover'],

	computed: {
		/**
		 * The index of each group's first option across the groups.
		 *
		 * @return {Array<number>}
		 */
		offsets() {
			const offsets = []
			let next = 0
			for (const group of this.groups) {
				offsets.push(next)
				next += group.items.length
			}
			return offsets
		},
	},

	methods: {
		t,

		/**
		 * The element id of an option.
		 *
		 * @param {number} index Its index across the groups.
		 * @return {string}
		 */
		optionId(index) {
			return `${this.listId}-option-${index}`
		},
	},
}
</script>
