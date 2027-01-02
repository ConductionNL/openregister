<!--
  SPDX-License-Identifier: EUPL-1.2
  SPDX-FileCopyrightText: 2026 Conduction B.V.
-->
<template>
	<div class="dsarPanel">
		<h2>{{ t('openregister', 'Data-subject access request') }}</h2>
		<p>
			{{
				t(
					'openregister',
					'Locate every object referencing a data subject (Art 15), preview an erasure (Art 17), or export their data (Art 20).',
				)
			}}
		</p>

		<div class="dsarForm">
			<NcTextField
				v-model="dsar.subject"
				:label="
					t(
						'openregister',
						'Subject identifier (email, BSN, name, etc.)',
					)
				"
				required />
			<NcTextField
				v-model="dsar.type"
				:label="
					t(
						'openregister',
						'Type filter (optional, e.g. email)',
					)
				" />
			<div class="dsarActions">
				<NcButton
					variant="primary"
					:disabled="!dsar.subject || loading"
					@click="runAccess">
					<template #icon>
						<Magnify :size="20" />
					</template>
					{{ t('openregister', 'Access (Art 15)') }}
				</NcButton>
				<NcButton
					variant="secondary"
					:disabled="!dsar.subject || loading"
					@click="runErasureDryRun">
					<template #icon>
						<EyeOutline :size="20" />
					</template>
					{{ t('openregister', 'Preview erasure') }}
				</NcButton>
				<NcButton
					variant="error"
					:disabled="
						!dsar.subject
						|| !dsarSummary
						|| !dsarSummary.matchedCount
						|| loading
					"
					@click="confirmErasure">
					<template #icon>
						<TrashCanOutline :size="20" />
					</template>
					{{ t('openregister', 'Erase (Art 17)') }}
				</NcButton>
				<NcButton
					variant="tertiary"
					:disabled="!dsar.subject || loading"
					@click="downloadPortability">
					<template #icon>
						<Download :size="20" />
					</template>
					{{ t('openregister', 'Portability (Art 20)') }}
				</NcButton>
			</div>
		</div>

		<div v-if="dsarResults" class="dsarResults">
			<h3>
				{{ t('openregister', 'Access results') }} ({{
					dsarResults.count
				}})
			</h3>
			<NcEmptyContent
				v-if="!dsarResults.count"
				:name="t('openregister', 'No matches')"
				:description="
					t(
						'openregister',
						'No personal data was found for this subject identifier.',
					)
				">
				<template #icon>
					<MagnifyClose :size="64" />
				</template>
			</NcEmptyContent>
			<ul v-else class="dsarResultsList">
				<li v-for="(entry, i) in dsarResults.results" :key="i">
					<details>
						<summary>
							<code>{{
								entry.object?.id ?? entry.object?.uuid
							}}</code>
							<span class="badge"
								>{{ entry.gdprEntities?.length ?? 0 }}
								{{ t('openregister', 'PII hits') }}</span
							>
						</summary>
						<pre class="dsarObjectPayload">{{
							JSON.stringify(entry, null, 2)
						}}</pre>
					</details>
				</li>
			</ul>
		</div>

		<div v-if="dsarSummary" class="dsarSummary">
			<h3>
				<template v-if="dsarSummary.dryRun">
					{{ t('openregister', 'Erasure preview') }}
				</template>
				<template v-else>
					{{ t('openregister', 'Erasure complete') }}
				</template>
			</h3>
			<p>
				{{
					t(
						'openregister',
						'{matched} object(s) matched. {erased} erased.',
						{
							matched: dsarSummary.matchedCount,
							erased: dsarSummary.erased?.length ?? 0,
						},
					)
				}}
			</p>
		</div>
	</div>

</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import { NcButton, NcEmptyContent, NcTextField } from '@nextcloud/vue'
import Download from 'vue-material-design-icons/Download.vue'
import EyeOutline from 'vue-material-design-icons/EyeOutline.vue'
import Magnify from 'vue-material-design-icons/Magnify.vue'
import MagnifyClose from 'vue-material-design-icons/MagnifyClose.vue'
import TrashCanOutline from 'vue-material-design-icons/TrashCanOutline.vue'
import { saveJson } from '../../../services/saveFile.js'
import { avgStore } from '../../../store/store.js'

/**
 * The question asked before an erasure runs.
 *
 * @param {number} count The number of objects the erasure would touch
 * @return {string} The question
 */
function erasureQuestion(count) {
	return t(
		'openregister',
		'Erase {count} object(s) for this subject? This action is logged in the audit trail.',
		{ count },
	)
}

/**
 * The DSAR tab of the AVG page (story openregister#21926): find every object
 * that references a data subject (Art 15), preview and run an erasure
 * (Art 17), or download the subject's data (Art 20). Cut from AvgIndex
 * because a subject search is not an index; registered as a `kind: "widget"`
 * entry and mounted by the `avg-dsar` widget of `src/manifest.d/avg-page.json`.
 */
export default {
	name: 'AvgDsarWidget',

	components: {
		NcButton,
		NcEmptyContent,
		NcTextField,
		Download,
		EyeOutline,
		Magnify,
		MagnifyClose,
		TrashCanOutline,
	},

	data() {
		return {
			dsar: {
				subject: '',
				type: '',
			},
		}
	},

	computed: {
		/**
		 * DSAR result rows from the AVG store.
		 *
		 * @return {object}
		 * @spec openspec/specs/avg-verwerkingsregister/spec.md
		 */
		dsarResults() {
			return avgStore.getDsarResults
		},

		/**
		 * DSAR summary from the AVG store.
		 *
		 * @return {object}
		 * @spec openspec/specs/avg-verwerkingsregister/spec.md
		 */
		dsarSummary() {
			return avgStore.getDsarSummary
		},

		/**
		 * Whether the AVG store is busy.
		 *
		 * @return {boolean}
		 * @spec openspec/specs/avg-verwerkingsregister/spec.md
		 */
		loading() {
			return avgStore.isLoading
		},
	},

	methods: {
		t,

		/**
		 * The data subject a request is about: the identifier, and its type
		 * when one is chosen.
		 *
		 * @return {{subject: string, type: string|undefined}} The subject
		 * @spec openspec/specs/avg-verwerkingsregister/spec.md
		 */
		subjectQuery() {
			return {
				subject: this.dsar.subject,
				type: this.dsar.type || undefined,
			}
		},

		/**
		 * Run a subject-access request.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/avg-verwerkingsregister/spec.md
		 */
		async runAccess() {
			try {
				await avgStore.runAccess(this.subjectQuery())
			} catch {
				// surfaced via store error
			}
		},

		/**
		 * Preview an erasure without changing anything.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/avg-verwerkingsregister/spec.md
		 */
		async runErasureDryRun() {
			try {
				await avgStore.runErasure({ ...this.subjectQuery(), dryRun: true })
			} catch {
				// surfaced via store error
			}
		},

		/**
		 * Run the erasure once the user confirms it.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/avg-verwerkingsregister/spec.md
		 */
		async confirmErasure() {
			if (!confirm(erasureQuestion(this.dsarSummary?.matchedCount ?? 0))) {
				return
			}
			try {
				await avgStore.runErasure({ ...this.subjectQuery(), dryRun: false })
			} catch {
				// surfaced via store error
			}
		},

		/**
		 * Run a portability export and download the result as JSON.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/avg-verwerkingsregister/spec.md
		 */
		async downloadPortability() {
			try {
				const data = await avgStore.runPortability(this.subjectQuery())
				if (!data) return
				saveJson(
					data,
					`avg-portability-${this.dsar.subject.replace(/[^a-z0-9]/gi, '-')}.json`,
				)
			} catch {
				// surfaced via store error
			}
		},
	},
}
</script>

<style scoped lang="scss">
.dsarPanel {
	padding: 16px;
}

.dsarForm {
	display: flex;
	flex-direction: column;
	gap: 12px;
	max-width: 600px;
	margin-bottom: 16px;
}

.dsarActions {
	display: flex;
	gap: 8px;
	flex-wrap: wrap;
}

.dsarResults,
.dsarSummary {
	margin-top: 24px;
	padding-top: 16px;
	border-top: 1px solid var(--color-border);
}

.dsarResultsList {
	list-style: none;
	padding: 0;
	display: flex;
	flex-direction: column;
	gap: 4px;
}

.dsarResultsList details {
	background: var(--color-background-hover);
	border-radius: var(--border-radius);
	padding: 8px 12px;
}

.dsarResultsList summary {
	cursor: pointer;
	display: flex;
	gap: 8px;
	align-items: center;
}

.dsarObjectPayload {
	white-space: pre-wrap;
	overflow-wrap: break-word;
	background: var(--color-main-background);
	padding: 8px;
	border-radius: var(--border-radius);
	max-height: 400px;
	overflow: auto;
}
</style>
