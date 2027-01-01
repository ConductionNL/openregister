<template>
	<SettingsSection
		id="register-descriptors"
		:name="t('openregister', 'Register descriptors')"
		:description="
			t(
				'openregister',
				'Apps ship their registers as descriptors that are imported when the app is installed or upgraded. Once an app\'s version stops changing that import never runs again, and a failed one is only written to the log. So a register can be missing on an instance that otherwise looks healthy. This is where you can see which ones landed.',
			)
		">
		<div class="descriptors">
			<div v-if="loading" class="descriptors__hint">
				<NcLoadingIcon :size="20" />
				{{ t('openregister', 'Reading descriptors …') }}
			</div>

			<div v-else-if="error" class="descriptors__hint descriptors__hint--bad">
				{{ error }}
			</div>

			<template v-else>
				<!-- The summary leads with what is wrong. A panel that opens on
				     "15 declared" and buries the absent ones reproduces the
				     silence it exists to break. -->
				<p class="descriptors__summary">
					<span
						v-if="absent > 0"
						class="descriptors__count descriptors__count--absent">
						{{
							n(
								'openregister',
								'%n register is missing',
								'%n registers are missing',
								absent,
							)
						}}
					</span>
					<span
						v-if="behind > 0"
						class="descriptors__count descriptors__count--behind">
						{{
							n(
								'openregister',
								'%n is out of date',
								'%n are out of date',
								behind,
							)
						}}
					</span>
					<span
						v-if="incomplete > 0"
						class="descriptors__count descriptors__count--absent">
						{{ t('openregister', 'Missing') }}: {{ incomplete }}
					</span>
					<span
						v-if="absent === 0 && behind === 0 && incomplete === 0"
						class="descriptors__count">
						{{
							t(
								'openregister',
								'Every declared register is present and current.',
							)
						}}
					</span>
					<span class="descriptors__count descriptors__count--muted">
						{{
							n(
								'openregister',
								'%n declared in total',
								'%n declared in total',
								total,
							)
						}}
					</span>
				</p>

				<table class="descriptors__table">
					<thead>
						<tr>
							<th scope="col">{{ t('openregister', 'App') }}</th>
							<th scope="col">{{ t('openregister', 'Register') }}</th>
							<th scope="col">{{ t('openregister', 'State') }}</th>
							<th scope="col">{{ t('openregister', 'Version') }}</th>
							<th scope="col">
								<span class="descriptors__sr">{{
									t('openregister', 'Actions')
								}}</span>
							</th>
						</tr>
					</thead>
					<tbody>
						<tr
							v-for="row in rows"
							:key="row.appId + '/' + row.slug"
							:class="rowClass(row)">
							<td>{{ row.appId }}</td>
							<td>
								{{ row.title }}
								<span class="descriptors__slug">{{ row.slug }}</span>
							</td>
							<td>
								<span
									class="descriptors__state"
									:class="'descriptors__state--' + row.state">
									{{ stateLabel(row.state, row) }}
								</span>
							</td>
							<td class="descriptors__versions">
								{{ versionLabel(row) }}
							</td>
							<td>
								<NcButton
									:disabled="busy === rowKey(row)"
									variant="secondary"
									@click="askToReimport(row)">
									<template #icon>
										<NcLoadingIcon
											v-if="busy === rowKey(row)"
											:size="20" />
										<Download v-else :size="20" />
									</template>
									{{
										row.state === 'absent'
											? t('openregister', 'Import')
											: t('openregister', 'Re-import')
									}}
								</NcButton>
							</td>
						</tr>
					</tbody>
				</table>

				<!-- The outcome is shown, never only logged. A button that
				     reports nothing is indistinguishable from one that did
				     nothing, which is the failure being repaired here. A
				     re-import that took authorization from the file over a
				     local change is a warning that names each block, not a
				     success: it can widen access on a schema an administrator
				     had tightened. -->
				<div
					v-if="outcome"
					class="descriptors__outcome"
					:class="outcomeClass"
					role="status">
					<p>{{ outcome.message }}</p>
					<ul
						v-if="outcome.replaced.length > 0"
						class="descriptors__replaced">
						<li
							v-for="item in outcome.replaced"
							:key="item.schema + '/' + item.path">
							{{ item.schema }}: {{ item.path }}
						</li>
					</ul>
				</div>
			</template>

			<ReimportDescriptorDialog
				v-if="confirming"
				:row="confirming"
				@cancel="cancelReimport"
				@confirm="confirmReimport" />
		</div>
	</SettingsSection>
</template>

<script>
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { NcButton, NcLoadingIcon } from '@nextcloud/vue'
import Download from 'vue-material-design-icons/Download.vue'
import SettingsSection from '../../../components/shared/SettingsSection.vue'
import ReimportDescriptorDialog from '../../../dialogs/settings/ReimportDescriptorDialog.vue'

/**
 * Register descriptors section.
 *
 * Eighteen of the fleet's apps ship a register descriptor and import it from a
 * Repair step. Repair steps run on install and `occ upgrade`, and `occ upgrade`
 * reports "No upgrade required" as soon as the app's version settles — so the
 * import can never run again. The steps are also documented never to throw: a
 * failure logs a warning and leaves the instance looking healthy.
 *
 * The consequence was found the expensive way. A dev instance was missing the
 * `flows` register entirely; two e2e suites died on the register lookup, and
 * establishing why took an account listing, a register dump and a read of the
 * Repair step's source. On the same instance, an `occ upgrade` that reported
 * complete success left 8 of 15 declared registers absent.
 *
 * So this panel leads with what is WRONG. The absent rows are the finding; a
 * panel that opened on a healthy total and made the reader hunt would be the
 * same silence in a nicer font.
 *
 * The re-import is always forced, because the import short-circuits on a
 * version comparison and the versions match in exactly the case somebody
 * presses this.
 */
export default {
	name: 'RegisterDescriptors',
	components: {
		Download,
		NcButton,
		NcLoadingIcon,
		ReimportDescriptorDialog,
		SettingsSection,
	},

	data() {
		return {
			rows: [],
			total: 0,
			absent: 0,
			behind: 0,
			incomplete: 0,
			loading: true,
			error: '',
			busy: '',
			outcome: null,
			confirming: null,
		}
	},

	computed: {
		/**
		 * The colour class of the outcome note: a re-import that replaced
		 * authorization is a warning even though it succeeded.
		 *
		 * @return {string} The modifier class.
		 *
		 * @spec openspec/specs/register-descriptor-admin/spec.md
		 */
		outcomeClass() {
			if (!this.outcome?.ok) {
				return 'descriptors__outcome--bad'
			}
			return this.outcome.replaced.length > 0
				? 'descriptors__outcome--warning'
				: 'descriptors__outcome--good'
		},
	},

	mounted() {
		this.load()
	},

	methods: {
		/**
		 * Stable identity for a row — an app may declare several registers.
		 *
		 * @param {object} row One inventory row.
		 * @return {string} The key.
		 *
		 * @spec openspec/specs/register-descriptor-admin/spec.md
		 */
		rowKey(row) {
			return `${row.appId}/${row.slug}`
		},

		/**
		 * Highlight anything that is not `current`.
		 *
		 * @param {object} row One inventory row.
		 * @return {string} The class, or empty.
		 *
		 * @spec openspec/specs/register-descriptor-admin/spec.md
		 */
		rowClass(row) {
			return row.state === 'current' ? '' : 'descriptors__row--attention'
		},

		/**
		 * The reader-facing name of a state. `absent` and `behind` stay distinct —
		 * they call for different actions and carry different risk.
		 *
		 * @param {string} state One of current/behind/absent/incomplete.
		 * @param {object|null} row The inventory row, for the missing schema slugs of an incomplete register.
		 * @return {string} The translated label.
		 *
		 * @spec openspec/specs/register-descriptor-admin/spec.md
		 */
		stateLabel(state, row = null) {
			if (state === 'incomplete') {
				return this.incompleteLabel(row)
			}
			if (state === 'absent') {
				return this.t('openregister', 'Missing')
			}
			if (state === 'behind') {
				return this.t('openregister', 'Out of date')
			}
			return this.t('openregister', 'Present')
		},

		/**
		 * The label of an incomplete register: the missing schema slugs after the word.
		 *
		 * @param {object|null} row The inventory row.
		 * @return {string} The translated label.
		 *
		 * @spec openspec/specs/register-descriptor-admin/spec.md
		 */
		incompleteLabel(row) {
			const slugs = (row?.missingSchemas ?? []).join(', ')
			const word = this.t('openregister', 'Missing')
			return slugs === '' ? word : word + ': ' + slugs
		},

		/**
		 * Installed-vs-shipped, rendered so the size of the gap is visible.
		 *
		 * @param {object} row One inventory row.
		 * @return {string} The translated version summary.
		 *
		 * @spec openspec/specs/register-descriptor-admin/spec.md
		 */
		versionLabel(row) {
			if (row.installedVersion === null) {
				return this.t('openregister', 'ships v{shipped}', {
					shipped: row.shippedVersion,
				})
			}
			if (row.state === 'behind') {
				return this.t('openregister', 'v{installed} → ships v{shipped}', {
					installed: row.installedVersion,
					shipped: row.shippedVersion,
				})
			}
			return `v${row.installedVersion}`
		},

		/**
		 * Read the inventory.
		 *
		 * @return {Promise<void>} Resolves once rows and counts are set.
		 *
		 * @spec openspec/specs/register-descriptor-admin/spec.md
		 */
		async load() {
			this.loading = true
			this.error = ''
			try {
				const response = await axios.get(
					generateUrl('/apps/openregister/api/v1/register-descriptors'),
				)
				this.showInventory(response.data)
			} catch (e) {
				this.error = this.inventoryFailure(e)
			} finally {
				this.loading = false
			}
		},

		/**
		 * Why the inventory could not be read, in the server's words or the
		 * request's own.
		 *
		 * @param {Error} e The failure.
		 * @return {string} The message.
		 *
		 * @spec openspec/specs/register-descriptor-admin/spec.md
		 */
		inventoryFailure(e) {
			return this.t(
				'openregister',
				'Could not read the descriptor inventory: {reason}',
				{
					// A refusal answers as problem details (detail/message),
					// the controller's own failures as { error }.
					reason:
						e?.response?.data?.error
						?? e?.response?.data?.detail
						?? e?.response?.data?.message
						?? e.message,
				},
			)
		},

		/**
		 * Take the rows and counts of an inventory answer.
		 *
		 * @param {object} data The inventory answer.
		 * @return {void}
		 *
		 * @spec openspec/specs/register-descriptor-admin/spec.md
		 */
		showInventory(data) {
			this.rows = data.results ?? []
			for (const key of ['total', 'absent', 'behind', 'incomplete']) {
				this[key] = data[key] ?? 0
			}
		},

		/**
		 * Ask before a re-import runs: it takes the file's authorization over
		 * a local change, and may re-import the app's other registers too.
		 *
		 * @param {object} row The row whose descriptor to re-import.
		 * @return {void}
		 *
		 * @spec openspec/specs/register-descriptor-admin/spec.md
		 */
		askToReimport(row) {
			this.confirming = row
		},

		/**
		 * Close the confirmation without importing.
		 *
		 * @return {void}
		 *
		 * @spec openspec/specs/register-descriptor-admin/spec.md
		 */
		cancelReimport() {
			this.confirming = null
		},

		/**
		 * The administrator confirmed: run the re-import of the asked row.
		 *
		 * @return {Promise<void>} Resolves once the outcome is rendered.
		 *
		 * @spec openspec/specs/register-descriptor-admin/spec.md
		 */
		async confirmReimport() {
			const row = this.confirming
			this.confirming = null
			if (row) {
				await this.reimport(row)
			}
		},

		/**
		 * Force a re-import and SHOW the outcome — a button that reports nothing
		 * is indistinguishable from one that did nothing. The authorization
		 * blocks the import took from the file over a local change are listed,
		 * schema and path, and make the outcome a warning.
		 *
		 * @param {object} row The row whose descriptor to re-import.
		 * @return {Promise<void>} Resolves once the outcome is rendered.
		 *
		 * @spec openspec/specs/register-descriptor-admin/spec.md
		 */
		async reimport(row) {
			this.busy = this.rowKey(row)
			this.outcome = null
			try {
				const response = await axios.post(this.importUrl(row))
				this.outcome = this.importedOutcome(row, response?.data)
				// Re-read rather than patch the row locally: the inventory is
				// the authority on what is now present, and a locally-optimistic
				// row would report success the import may not have achieved.
				await this.load()
			} catch (e) {
				this.outcome = this.failedImportOutcome(e)
			} finally {
				this.busy = ''
			}
		},

		/**
		 * The outcome of an import the server accepted: which register came
		 * from which app, and the authorization blocks it took from the file
		 * over a local change.
		 *
		 * @param {object} row The re-imported row.
		 * @param {object|undefined} data The import answer.
		 * @return {{ok: boolean, message: string, replaced: Array}} The outcome.
		 *
		 * @spec openspec/specs/register-descriptor-admin/spec.md
		 */
		importedOutcome(row, data) {
			const replaced = Array.isArray(data?.replaced) ? data.replaced : []
			const count = data?.counts?.authorizationReplaced ?? replaced.length
			let message = this.importedNote(row)
			if (count > 0 || replaced.length > 0) {
				message += ' ' + this.takenOverNote(Math.max(count, replaced.length))
			}
			return { ok: true, message, replaced }
		},

		/**
		 * The URL that re-imports a row's descriptor.
		 *
		 * @param {object} row The row to re-import.
		 * @return {string} The URL.
		 *
		 * @spec openspec/specs/register-descriptor-admin/spec.md
		 */
		importUrl(row) {
			return generateUrl(
				`/apps/openregister/api/v1/register-descriptors/${row.appId}/${row.slug}/import`,
			)
		},

		/**
		 * The note naming the register imported and the app it came from.
		 *
		 * @param {object} row The re-imported row.
		 * @return {string} The note.
		 *
		 * @spec openspec/specs/register-descriptor-admin/spec.md
		 */
		importedNote(row) {
			return this.t('openregister', '{register} was imported from {app}.', {
				register: row.title,
				app: row.appId,
			})
		},

		/**
		 * The note on how many authorization blocks the import took from the
		 * file over a local change.
		 *
		 * @param {number} count The number of blocks taken over.
		 * @return {string} The note.
		 *
		 * @spec openspec/specs/register-descriptor-admin/spec.md
		 */
		takenOverNote(count) {
			return this.t(
				'openregister',
				'Authorization taken from the file over a local change: {count}.',
				{ count },
			)
		},

		/**
		 * The outcome of an import that failed, worded from the server's reason
		 * or error, else the request's own message.
		 *
		 * @param {Error} e The failure.
		 * @return {{ok: boolean, message: string, replaced: Array}} The outcome.
		 *
		 * @spec openspec/specs/register-descriptor-admin/spec.md
		 */
		failedImportOutcome(e) {
			return {
				ok: false,
				message: this.t('openregister', 'Import failed: {reason}', {
					reason:
						e?.response?.data?.reason
						?? e?.response?.data?.error
						?? e?.response?.data?.detail
						?? e?.response?.data?.message
						?? e.message,
				}),

				replaced: [],
			}
		},
	},
}
</script>

<style scoped lang="scss">
@use '../../../styles/common.scss' as *;

.descriptors__summary {
	display: flex;
	flex-wrap: wrap;
	gap: 0.75rem;
	margin-bottom: 0.75rem;
}

.descriptors__count {
	font-weight: 600;
}

.descriptors__count--absent {
	color: var(--color-error);
}

.descriptors__count--behind {
	color: var(--color-warning);
}

.descriptors__count--muted {
	color: var(--color-text-maxcontrast);
	font-weight: normal;
}

.descriptors__table {
	width: 100%;
	border-collapse: collapse;
}

.descriptors__table th,
.descriptors__table td {
	text-align: left;
	padding: 0.4rem 0.5rem;
	border-bottom: 1px solid var(--color-border);
}

.descriptors__row--attention {
	background-color: var(--color-background-hover);
}

.descriptors__slug {
	display: block;
	color: var(--color-text-maxcontrast);
	font-size: 0.85em;
}

.descriptors__state--absent {
	color: var(--color-error);
	font-weight: 600;
}

.descriptors__state--incomplete {
	color: var(--color-error);
	font-weight: 600;
}

.descriptors__state--behind {
	color: var(--color-warning);
	font-weight: 600;
}

.descriptors__versions {
	white-space: nowrap;
	color: var(--color-text-maxcontrast);
}

.descriptors__hint {
	display: flex;
	align-items: center;
	gap: 0.5rem;
	margin-top: 0.75rem;
}

.descriptors__hint--bad {
	color: var(--color-error);
}

.descriptors__outcome {
	margin-top: 0.75rem;
}

.descriptors__outcome--good {
	color: var(--color-success);
}

.descriptors__outcome--warning {
	color: var(--color-warning-text, var(--color-warning));
}

.descriptors__outcome--bad {
	color: var(--color-error);
}

.descriptors__replaced {
	margin: 0.25rem 0 0 1.25rem;
	list-style: disc;
}

.descriptors__sr {
	@include visually-hidden;
}
</style>
