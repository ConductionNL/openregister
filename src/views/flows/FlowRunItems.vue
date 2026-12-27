<!--
  SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  SPDX-License-Identifier: EUPL-1.2
-->

<!--
  The items a run carried, on the run page: the exact count, the sample the
  run read serves, a page of that sample at a time, and the sample of each
  place. The read never serves every item of a large run, so a run of
  thousands of items opens as fast as a run of five.

  @spec openspec/changes/flow-run-log-size/specs/flow-runs/spec.md#requirement-the-run-page-shows-a-runs-items-as-a-count-and-a-paged-sample
-->
<template>
	<div class="runItems" data-testid="run-items">
		<p v-if="empty" class="runItems__muted">
			{{ t('openregister', 'This run kept no items.') }}
		</p>
		<template v-if="sample.count > 0">
			<p class="runItems__muted" data-testid="run-items-count">
				{{
					t('openregister', 'Showing {showing} of {total} items', {
						showing: sample.items.length,
						total: sample.count,
					})
				}}
			</p>
			<ol class="runItems__list">
				<li v-for="(item, index) in current.items" :key="index">
					<pre>{{ pretty(item) }}</pre>
				</li>
			</ol>
			<div
				v-if="current.pages > 1"
				class="runItems__pager"
				data-testid="run-items-pager">
				<button
					type="button"
					:disabled="current.page <= 1"
					@click="page = current.page - 1">
					{{ t('openregister', 'Previous page') }}
				</button>
				<span>{{
					t('openregister', 'Page {current} of {total}', {
						current: current.page,
						total: current.pages,
					})
				}}</span>
				<button
					type="button"
					:disabled="current.page >= current.pages"
					@click="page = current.page + 1">
					{{ t('openregister', 'Next page') }}
				</button>
			</div>
		</template>
		<details
			v-for="place in places"
			:key="place.place"
			class="runItems__place"
			data-testid="run-items-place">
			<summary>
				{{ t('openregister', 'Place') }}
				<span class="mono">{{ place.place }}</span>
			</summary>
			<pre v-for="(item, index) in place.items" :key="index">{{
				pretty(item)
			}}</pre>
		</details>
	</div>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import { itemPage, placeSamples, runItemSample } from './flowRunItems.js'

export default {
	name: 'FlowRunItems',

	props: {
		/**
		 * The run, as the run read serves it: `items` and `placeItems` sampled,
		 * with `itemCount` and `itemsTruncated`.
		 */
		run: {
			type: Object,
			required: true,
		},
	},

	data() {
		return {
			page: 1,
		}
	},

	computed: {
		/**
		 * @spec openspec/changes/flow-run-log-size/specs/flow-runs/spec.md#requirement-the-run-page-shows-a-runs-items-as-a-count-and-a-paged-sample
		 */
		sample() {
			return runItemSample(this.run)
		},

		/**
		 * @spec openspec/changes/flow-run-log-size/specs/flow-runs/spec.md#requirement-the-run-page-shows-a-runs-items-as-a-count-and-a-paged-sample
		 */
		current() {
			return itemPage(this.sample.items, this.page)
		},

		/**
		 * @spec openspec/changes/flow-run-log-size/specs/flow-runs/spec.md#requirement-the-run-page-shows-a-runs-items-as-a-count-and-a-paged-sample
		 */
		places() {
			return placeSamples(this.run)
		},

		/**
		 * @spec openspec/changes/flow-run-log-size/specs/flow-runs/spec.md#requirement-the-run-page-shows-a-runs-items-as-a-count-and-a-paged-sample
		 */
		empty() {
			return this.sample.count === 0 && this.places.length === 0
		},
	},

	methods: {
		t,

		/**
		 * An item as indented JSON, or as text when JSON cannot hold it.
		 *
		 * @param {unknown} item The item.
		 * @return {string} The item as text.
		 */
		pretty(item) {
			try {
				return JSON.stringify(item ?? null, null, 2)
			} catch {
				return String(item)
			}
		},
	},
}
</script>

<style scoped lang="scss">
.runItems__muted {
	color: var(--color-text-maxcontrast);
}

.runItems__list {
	margin: 0;
	padding: 0;
	list-style: none;
}

.runItems__pager {
	display: flex;
	gap: 8px;
	align-items: center;
	margin-top: 8px;
}

.runItems__place {
	margin-top: 12px;
}
</style>
