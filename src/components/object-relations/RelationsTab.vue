<!--
SPDX-FileCopyrightText: 2026 Conduction <info@conduction.nl>
SPDX-License-Identifier: EUPL-1.2
-->
<template>
	<div class="relations-tab">
		<!-- Type filter chips -->
		<div v-if="!loading && relations.length > 0" class="relations-tab__filters">
			<NcCheckboxRadioSwitch
				v-for="type in availableTypes"
				:key="type"
				:modelValue="selectedTypes.includes(type)"
				type="button"
				@update:modelValue="toggleType(type)">
				{{ typeLabels[type] || type }}
			</NcCheckboxRadioSwitch>
		</div>

		<!-- Loading state -->
		<div v-if="loading" class="relations-tab__loading">
			<NcLoadingIcon :size="44" />
		</div>

		<!-- Error state -->
		<TabErrorState
			v-else-if="error"
			:name="t('openregister', 'Failed to load related entities')"
			:description="errorMessage" />

		<!-- Empty state -->
		<NcEmptyContent
			v-else-if="visibleRelations.length === 0"
			:name="t('openregister', 'No related entities')"
			:description="
				t(
					'openregister',
					'Linked emails, calendar events, contacts and Deck cards will appear here.',
				)
			">
			<template #icon>
				<LinkVariantOff :size="44" />
			</template>
		</NcEmptyContent>

		<!-- Timeline -->
		<ol v-else class="relations-tab__timeline">
			<li
				v-for="entry in visibleRelations"
				:key="entry.id"
				class="relations-tab__entry"
				:class="`relations-tab__entry--${entry.type}`">
				<div class="relations-tab__icon">
					<EmailOutline v-if="entry.type === 'email'" :size="20" />
					<CalendarOutline v-else-if="entry.type === 'event'" :size="20" />
					<AccountOutline
						v-else-if="entry.type === 'contact'"
						:size="20" />
					<TableLargePlus v-else-if="entry.type === 'deck'" :size="20" />
					<LinkVariant v-else :size="20" />
				</div>
				<div class="relations-tab__body">
					<div class="relations-tab__title">
						{{ entry.title || t('openregister', '(no title)') }}
					</div>
					<div class="relations-tab__meta">
						<span class="relations-tab__type-badge">{{
							typeLabels[entry.type] || entry.type
						}}</span>
						<span v-if="entry.subtitle" class="relations-tab__separator"
							>&middot;</span
						>
						<span
							v-if="entry.subtitle"
							class="relations-tab__subtitle"
							>{{ entry.subtitle }}</span
						>
						<span v-if="entry.timestamp" class="relations-tab__separator"
							>&middot;</span
						>
						<span v-if="entry.timestamp" class="relations-tab__date">{{
							formatDate(entry.timestamp)
						}}</span>
					</div>
				</div>
			</li>
		</ol>
	</div>
</template>

<script>
import axios from '@nextcloud/axios'
import { translate as t } from '@nextcloud/l10n'
import { NcCheckboxRadioSwitch, NcEmptyContent, NcLoadingIcon } from '@nextcloud/vue'
import AccountOutline from 'vue-material-design-icons/AccountOutline.vue'
import CalendarOutline from 'vue-material-design-icons/CalendarOutline.vue'
import EmailOutline from 'vue-material-design-icons/EmailOutline.vue'
import LinkVariant from 'vue-material-design-icons/LinkVariant.vue'
import LinkVariantOff from 'vue-material-design-icons/LinkVariantOff.vue'
import TableLargePlus from 'vue-material-design-icons/TableLargePlus.vue'
import TabErrorState from '../shared/TabErrorState.vue'
import { relationLoad } from './relationLoad.js'
import { relationTab } from './relationTab.js'

/**
 * Fallback counter for the timeline row key below.
 *
 * Only used when the backend row carries no `id`, `uid` or `uuid` of its own.
 * Was `Math.random()`, the same shape CodeQL flagged as js/insecure-randomness
 * in AppTab.vue (alert 1885): this key is a Vue list key, never a secret, so the
 * RNG buys nothing and a counter cannot collide within a session. Not
 * `crypto.randomUUID()` — secure-context only, undefined over plain http.
 *
 * @type {number}
 */
let fallbackRelationId = 0

/** The fields a relation row's title, subtitle and timestamp come from, first set wins. */
const RELATION_FIELDS = {
	title: ['title', 'subject', 'summary', 'displayName', 'name'],
	subtitle: ['subtitle'],
	timestamp: ['timestamp', 'receivedAt', 'startsAt', 'createdAt', 'updatedAt'],
}

/** Per relation type, the fields its title and subtitle fall back to. */
const TYPE_FALLBACK_FIELDS = new Map([
	['email', { title: [], subtitle: ['fromEmail', 'from'] }],
	['contact', { title: ['fullName', 'email'], subtitle: [] }],
])

const NO_FALLBACK_FIELDS = { title: [], subtitle: [] }

/**
 * The first set value among some fields of a raw relation.
 *
 * @param {object} raw The raw relation.
 * @param {Array<string>} fields The fields, in order.
 * @return {*} The first truthy value, or undefined.
 */
function firstSet(raw, fields) {
	return fields.map((field) => raw[field]).find(Boolean)
}

/**
 * RelationsTab — unified timeline of every entity linked to an object.
 *
 * Reads `GET /api/objects/{register}/{schema}/{id}/relations` (RelationsController),
 * which aggregates emails / calendar events / contacts / Deck cards into a single
 * payload. The query parameter `view=timeline` requests a flat, time-sorted shape;
 * `types=…` narrows the response to a subset.
 *
 * The component normalises whichever shape the backend returns into a single
 * `relations[]` array of `{ id, type, title, subtitle, timestamp }` records, then
 * filters client-side by type so the chip toggles do not require a refetch.
 *
 * Spec: openspec/changes/nextcloud-entity-relations/specs/unified-relations-api/spec.md
 */
/**
 * The title and subtitle of a relation entry: the shared fields first, then
 * the fallback fields of its type.
 *
 * @param {object} raw The entry as the API returned it
 * @param {string} type The entry's type
 * @return {{title: string, subtitle: string}} The texts
 */
function entryTexts(raw, type) {
	const fallback = TYPE_FALLBACK_FIELDS.get(type) || NO_FALLBACK_FIELDS
	const title = firstSet(raw, [...RELATION_FIELDS.title, ...fallback.title]) || ''
	const subtitle =
		firstSet(raw, [...RELATION_FIELDS.subtitle, ...fallback.subtitle]) || ''
	return { title, subtitle }
}

/**
 * The buckets of a typed envelope in display order: each type with the
 * envelope keys it may arrive under, first filled key wins.
 */
const TYPED_BUCKETS = [
	['email', ['emails']],
	['event', ['events']],
	['contact', ['contacts']],
	['deck', ['deck', 'deckCards']],
]

/**
 * The first filled bucket among `keys` of the envelope, else an empty list.
 *
 * @param {object|null} data The envelope
 * @param {Array<string>} keys The keys the bucket may arrive under
 * @return {Iterable<object>} The bucket
 */
function bucketOf(data, keys) {
	return keys.map((key) => data?.[key]).find(Boolean) || []
}

/**
 * The items of a typed envelope, each marked with its type, in bucket order:
 * emails, events, contacts, then deck cards.
 *
 * @param {object|null} data The envelope
 * @return {Array<object>} The items
 */
function typedItems(data) {
	return TYPED_BUCKETS.flatMap(([type, keys]) =>
		[...bucketOf(data, keys)].map((item) => ({ ...item, type })),
	)
}

/**
 * Sort entries newest first, undated last.
 *
 * @param {Array<object>} entries The entries; sorted in place
 * @return {Array<object>} The entries
 */
function newestFirst(entries) {
	entries.sort((a, b) => {
		const aT = a.timestamp ? new Date(a.timestamp).getTime() : 0
		const bT = b.timestamp ? new Date(b.timestamp).getTime() : 0
		return bT - aT
	})
	return entries
}

export default {
	name: 'RelationsTab',

	components: {
		TabErrorState,
		NcEmptyContent,
		NcLoadingIcon,
		NcCheckboxRadioSwitch,
		LinkVariant,
		LinkVariantOff,
		EmailOutline,
		CalendarOutline,
		AccountOutline,
		TableLargePlus,
	},

	mixins: [relationTab, relationLoad],

	data() {
		return {
			loading: false,
			relations: [],
			selectedTypes: ['email', 'event', 'contact', 'deck'],
			typeLabels: {
				email: t('openregister', 'Emails'),
				event: t('openregister', 'Events'),
				contact: t('openregister', 'Contacts'),
				deck: t('openregister', 'Deck'),
			},
		}
	},

	computed: {
		/**
		 * @spec exclude computed distinct relation-type list for filters, UI plumbing
		 */
		availableTypes() {
			const set = new Set()
			for (const r of this.relations) {
				if (r.type) {
					set.add(r.type)
				}
			}

			return Array.from(set)
		},

		/**
		 * @spec exclude computed type-filtered relation list for display, UI plumbing
		 */
		visibleRelations() {
			if (this.selectedTypes.length === 0) {
				return this.relations
			}

			return this.relations.filter((r) => this.selectedTypes.includes(r.type))
		},
	},

	methods: {
		/**
		 * Fetch the unified relations payload (view=timeline) for the current object.
		 *
		 * @spec openspec/changes/retrofit-2026-05-24-data-integrity-relations/tasks.md#task-3
		 * @return {Promise<void>}
		 */
		async load() {
			await this.runLoad(async () => {
				const response = await axios.get(this.objectApiUrl('/relations'), {
					params: { view: 'timeline' },
				})
				this.relations = this.normaliseResponse(response.data)
			})
		},

		/**
		 * @param {Array<object>|object} data
		 * @spec exclude client-side normalisation of timeline/envelope response shapes for display, UI plumbing
		 */
		normaliseResponse(data) {
			// The unified endpoint may return either a flat timeline array
			// (`view=timeline`) or a typed envelope (`{ emails: [...], events: [...] }`).
			// Normalise both into a single `[ { id, type, title, subtitle, timestamp } ]`.
			if (Array.isArray(data)) {
				return data.map(this.normaliseEntry)
			}

			if (Array.isArray(data?.results)) {
				return data.results.map(this.normaliseEntry)
			}

			const out = typedItems(data).map(this.normaliseEntry)
			return newestFirst(out)
		},

		/**
		 * @param {object} raw
		 * @spec exclude client-side normalisation of a single relation entry for display, UI plumbing
		 */
		normaliseEntry(raw) {
			const type = firstSet(raw, ['type', 'entityType']) || 'unknown'
			const { title, subtitle } = entryTexts(raw, type)
			const timestamp = firstSet(raw, RELATION_FIELDS.timestamp) || null

			// Hoisted so the property stays on one line: prettier wraps a long
			// `id:` across lines, and eslint's vue/new-line-between-multi-line-property
			// then demands a blank line after it. The `||` chain still
			// short-circuits, so the counter only advances when it is used.
			const id =
				firstSet(raw, ['id', 'uid', 'uuid'])
				|| `${type}-${++fallbackRelationId}`

			return {
				id,
				type,
				title,
				subtitle,
				timestamp,
			}
		},

		/**
		 * @param {string} type
		 * @spec exclude local type-filter toggle plumbing, UI plumbing
		 */
		toggleType(type) {
			if (this.selectedTypes.includes(type)) {
				this.selectedTypes = this.selectedTypes.filter((t) => t !== type)
			} else {
				this.selectedTypes = [...this.selectedTypes, type]
			}
		},
	},
}
</script>

<style scoped>
.relations-tab__loading {
	display: flex;
	justify-content: center;
	padding: 2em 0;
}

.relations-tab__filters {
	display: flex;
	flex-wrap: wrap;
	gap: 6px;
	padding: 8px 12px;
	border-bottom: 1px solid var(--color-border);
}

.relations-tab__timeline {
	list-style: none;
	margin: 0;
	padding: 0;
}

.relations-tab__entry {
	display: flex;
	align-items: flex-start;
	gap: 12px;
	padding: 10px 12px;
	border-bottom: 1px solid var(--color-border);
}

.relations-tab__entry:last-child {
	border-bottom: none;
}

.relations-tab__icon {
	flex-shrink: 0;
	margin-top: 2px;
	color: var(--color-text-maxcontrast);
}

.relations-tab__body {
	flex-grow: 1;
	min-width: 0;
}

.relations-tab__title {
	font-weight: 500;
	white-space: nowrap;
	overflow: hidden;
	text-overflow: ellipsis;
}

.relations-tab__meta {
	display: flex;
	flex-wrap: wrap;
	gap: 6px;
	color: var(--color-text-maxcontrast);
	font-size: 0.85em;
}

.relations-tab__type-badge {
	background: var(--color-background-dark);
	border-radius: var(--border-radius);
	padding: 0 6px;
	text-transform: capitalize;
}
</style>
