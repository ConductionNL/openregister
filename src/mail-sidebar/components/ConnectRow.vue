<!--
SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
SPDX-License-Identifier: EUPL-1.2
-->
<template>
	<div class="or-connect-row">
		<div class="or-connect-row__bar">
			<NcTextField
				ref="field"
				class="or-connect-row__field"
				:modelValue="term"
				:label="t('openregister', 'Connect to')"
				:placeholder="t('openregister', 'Number or words')"
				:showTrailingButton="true"
				:trailingButtonLabel="t('openregister', 'Search')"
				:disabled="!!busy"
				role="combobox"
				aria-autocomplete="list"
				:aria-expanded="open ? 'true' : 'false'"
				:aria-controls="listId"
				:aria-activedescendant="
					activeIndex >= 0 ? `${listId}-option-${activeIndex}` : undefined
				"
				data-testid="or-connect-field"
				@update:modelValue="onType"
				@trailingButtonClick="searchNow"
				@keydown="onKeydown">
				<template #trailing-button-icon>
					<Magnify :size="20" />
				</template>
			</NcTextField>
			<NcActions
				v-if="createables.length > 0"
				class="or-connect-row__create"
				variant="primary"
				:ariaLabel="t('openregister', 'New from this email')"
				:disabled="!!busy"
				data-testid="or-connect-create">
				<template #icon>
					<Plus :size="20" />
				</template>
				<NcActionCaption :name="t('openregister', 'New from this email')" />
				<NcActionButton
					v-for="entry in createables"
					:key="entry.schema.id"
					:closeAfterClick="true"
					@click="$emit('create', entry.schema)">
					{{ entry.label }}
				</NcActionButton>
			</NcActions>
		</div>
		<p v-if="busy" class="or-connect-row__busy" role="status">
			<NcLoadingIcon :size="16" />
			<span>{{ busy }}</span>
		</p>
		<ConnectResults
			v-else-if="open"
			:listId="listId"
			:groups="groups"
			:term="term"
			:activeIndex="activeIndex"
			:loading="loading"
			:empty="empty"
			@hover="activeIndex = $event"
			@pick="pick" />
	</div>
</template>

<script>
/**
 * The one row at the top of the Mail panel's Koppelingen: a field that
 * searches every kind of item the mail can be connected to at once, a
 * magnifier that searches now, and a plus that creates a new item from the
 * mail. Typing searches after 300 ms from two characters on; Enter searches
 * at once (also for a short number) or, with a match active, connects it;
 * Down and Up move through the matches across the groups; Esc closes them.
 *
 * @spec openspec/specs/mail-sidebar/spec.md
 */
import { translate as t } from '@nextcloud/l10n'
import {
	NcActionButton,
	NcActionCaption,
	NcActions,
	NcLoadingIcon,
	NcTextField,
} from '@nextcloud/vue'
import Magnify from 'vue-material-design-icons/Magnify.vue'
import Plus from 'vue-material-design-icons/Plus.vue'
import ConnectResults from './ConnectResults.vue'

/** How long typing waits before it searches. */
export const SEARCH_DELAY = 300

/** The shortest typed term that searches on its own. */
export const MIN_TERM = 2

/** The method that handles each key the field reacts to. */
const KEY_METHODS = new Map([
	['ArrowDown', 'onArrow'],
	['ArrowUp', 'onArrow'],
	['Enter', 'onEnter'],
	['Escape', 'onEscape'],
])

let rows = 0

export default {
	name: 'ConnectRow',
	components: {
		ConnectResults,
		Magnify,
		NcActionButton,
		NcActionCaption,
		NcActions,
		NcLoadingIcon,
		NcTextField,
		Plus,
	},

	props: {
		/** The typed words. */
		term: { type: String, default: '' },
		/** The matches, grouped per kind (see ConnectResults). */
		groups: { type: Array, default: () => [] },
		/** A search is running. */
		loading: { type: Boolean, default: false },
		/** The words the last finished search was for; '' before any. */
		searched: { type: String, default: '' },
		/** `[{schema, label}]`: what the plus can create from the mail. */
		createables: { type: Array, default: () => [] },
		/** What is happening instead of searching ("Connecting …"); '' when nothing. */
		busy: { type: String, default: '' },
	},

	emits: ['update:term', 'search', 'link', 'create'],

	data() {
		rows += 1
		return {
			listId: `or-connect-results-${rows}`,
			activeIndex: -1,
			closed: false,
		}
	},

	computed: {
		/**
		 * Every match in the order shown.
		 *
		 * @return {Array<{group: object, entry: object}>}
		 */
		flat() {
			return this.groups.flatMap((group) =>
				group.items.map((entry) => ({ group, entry })),
			)
		},

		empty() {
			return (
				!this.loading
				&& this.searched !== ''
				&& this.searched === this.term
				&& this.flat.length === 0
			)
		},

		open() {
			return (
				!this.closed
				&& this.term !== ''
				&& (this.loading || this.flat.length > 0 || this.empty)
			)
		},
	},

	watch: {
		groups() {
			this.activeIndex = -1
		},
	},

	beforeUnmount() {
		clearTimeout(this.timer)
	},

	methods: {
		t,

		/**
		 * Typing: remember the words and search once typing pauses.
		 *
		 * @param {string} value The field's value.
		 */
		onType(value) {
			const term = String(value ?? '')
			this.closed = false
			this.$emit('update:term', term)
			clearTimeout(this.timer)
			if (term.trim().length >= MIN_TERM) {
				this.timer = setTimeout(
					() => this.$emit('search', term.trim()),
					SEARCH_DELAY,
				)
			}
		},

		/**
		 * Search the typed words now, however short.
		 */
		searchNow() {
			clearTimeout(this.timer)
			this.closed = false
			const term = this.term.trim()
			if (term !== '') this.$emit('search', term)
		},

		/**
		 * Arrows, Enter and Esc in the field.
		 *
		 * @param {KeyboardEvent} event The key.
		 */
		onKeydown(event) {
			const method = KEY_METHODS.get(event.key)
			if (method) this[method](event)
		},

		/**
		 * Down and Up: move the active match, wrapping across the groups.
		 *
		 * @param {KeyboardEvent} event The key.
		 */
		onArrow(event) {
			if (this.flat.length === 0) return
			event.preventDefault()
			this.closed = false
			const step = event.key === 'ArrowDown' ? 1 : -1
			this.activeIndex =
				(this.activeIndex + step + this.flat.length) % this.flat.length
		},

		/**
		 * Enter: connect the active match, or else search now.
		 *
		 * @param {KeyboardEvent} event The key.
		 */
		onEnter(event) {
			event.preventDefault()
			const active = this.open ? this.flat[this.activeIndex] : null
			if (active) {
				this.pick(active.entry)
				return
			}
			this.searchNow()
		},

		/**
		 * Esc: close the open matches and keep the words.
		 *
		 * @param {KeyboardEvent} event The key.
		 */
		onEscape(event) {
			if (!this.open) return
			event.stopPropagation()
			this.closed = true
			this.activeIndex = -1
		},

		/**
		 * Connect a match.
		 *
		 * @param {object} entry The match.
		 */
		pick(entry) {
			const found = this.flat.find((row) => row.entry === entry)
			if (!found) return
			this.activeIndex = -1
			this.$emit('link', { schema: found.group.schema, object: entry.object })
		},

		/**
		 * Put the cursor in the field.
		 */
		focus() {
			this.$refs.field?.focus?.()
		},
	},
}
</script>
