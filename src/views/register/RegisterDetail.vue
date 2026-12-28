<script setup>
import { showError, showSuccess } from '@nextcloud/dialogs'
import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import formatBytes from '../../services/formatBytes.js'
import { hasLoadedCharts } from '../../store/modules/dashboardLoaded.js'
import {
	configurationStore,
	dashboardStore,
	navigationStore,
	registerStore,
	schemaStore,
} from '../../store/store.js'

/**
 * Adds the translated label to an identifier row.
 *
 * @param {{key: string, value: string}} item The row.
 * @return {{key: string, value: string, label: string}} The labelled row.
 */
function labelIdentifier(item) {
	const labels = {
		id: t('openregister', 'ID'),
		// 'UUID:' is the catalogue's existing key; the colon is dropped for a label.
		uuid: t('openregister', 'UUID:').replace(/:$/, ''),
		slug: t('openregister', 'Slug'),
	}
	return { ...item, label: labels[item.key] }
}

/**
 * Puts an identifier on the clipboard and says so.
 *
 * @param {{value: string}} item The row to copy.
 * @return {Promise<void>}
 */
async function copyIdentifier(item) {
	try {
		await navigator.clipboard.writeText(item.value)
		showSuccess(t('openregister', 'Copied'))
	} catch {
		showError(t('openregister', 'That did not work. Try again later.'))
	}
}
</script>

<template>
	<NcAppContent>
		<CnDetailPage
			:documentationUrl="documentationUrl"
			:title="register?.title || ''"
			:loading="dashboardStore.loading || hydrating"
			:loadingLabel="t('openregister', 'Loading register data...')"
			:error="
				!!dashboardStore.error
				|| (!dashboardStore.loading && !hydrating && !register)
			"
			:errorMessage="
				dashboardStore.error || t('openregister', 'Register not found')
			"
			:statsTitle="
				registerStats ? t('openregister', 'Register statistics') : ''
			"
			:statsColumns="
				registerStats
					? [
							{ key: 'type', label: t('openregister', 'Type') },
							{ key: 'total', label: t('openregister', 'Total') },
							{ key: 'size', label: t('openregister', 'Size') },
						]
					: []
			">
			<!-- Header actions: the register's API page -->
			<template v-if="register" #actions>
				<NcButton
					data-testid="register-api-action"
					@click="
						$router.push({
							name: 'registerApi',
							params: { id: register.id },
						})
					">
					{{ t('openregister', 'API page') }}
				</NcButton>
			</template>

			<!-- Error actions -->
			<template #error-actions>
				<NcButton @click="$router.push('/registers')">
					{{ t('openregister', 'Back to registers') }}
				</NcButton>
			</template>

			<!-- Custom stats rows (uses formatBytes formatting) -->
			<template v-if="registerStats" #stats-rows>
				<tr>
					<td>{{ t('openregister', 'Objects') }}</td>
					<td>{{ registerStats.objects?.total || 0 }}</td>
					<td>{{ formatBytes(registerStats.objects?.size || 0) }}</td>
				</tr>
				<tr class="cn-detail-page__stats-row--sub">
					<td class="cn-detail-page__stats-cell--indented">
						{{ t('openregister', 'Invalid') }}
					</td>
					<td>{{ registerStats.objects?.invalid || 0 }}</td>
					<td>-</td>
				</tr>
				<tr class="cn-detail-page__stats-row--sub">
					<td class="cn-detail-page__stats-cell--indented">
						{{ t('openregister', 'Deleted') }}
					</td>
					<td>{{ registerStats.objects?.deleted || 0 }}</td>
					<td>-</td>
				</tr>
				<tr>
					<td>{{ t('openregister', 'Files') }}</td>
					<td>{{ registerStats.files?.total || 0 }}</td>
					<td>{{ formatBytes(registerStats.files?.size || 0) }}</td>
				</tr>
				<tr>
					<td>{{ t('openregister', 'Logs') }}</td>
					<td>{{ registerStats.logs?.total || 0 }}</td>
					<td>{{ formatBytes(registerStats.logs?.size || 0) }}</td>
				</tr>
				<tr>
					<td>{{ t('openregister', 'Schemas') }}</td>
					<td>{{ registerStats.schemas || 0 }}</td>
					<td>-</td>
				</tr>
			</template>

			<!-- The register's own body: charts, then its schemas as cards or as a
			     diagram. In the footer slot because CnDetailPage renders its default
			     slot only when there is NO statistics table, and this page has one:
			     as default-slot content all of it was silently dropped. -->
			<template #footer>
				<!-- Identifiers: what another system needs to call this register -->
				<CnDetailGrid
					v-if="register && identifierItems.length"
					class="registerIdentifiers"
					data-testid="register-identifiers"
					:items="identifierItems.map(labelIdentifier)">
					<template
						v-for="(item, index) in identifierItems"
						:key="item.key"
						#[`item-${index}`]>
						<span class="registerIdentifiers__value">
							<code>{{ item.value }}</code>
							<NcButton
								:data-testid="`register-copy-${item.key}`"
								:aria-label="
									t('openregister', 'Copy {name}', {
										name: labelIdentifier(item).label,
									})
								"
								@click="copyIdentifier(item)">
								{{ t('openregister', 'Copy') }}
							</NcButton>
						</span>
					</template>
				</CnDetailGrid>

				<!-- Charts -->
				<DetailChartGrid
					:chartData="dashboardStore.chartData"
					distributionKey="objectsBySchema"
					distributionTitle="Objects by schema"
					:auditOptions="auditTrailChartOptions"
					:distributionOptions="schemaChartOptions"
					:sizeOptions="sizeChartOptions" />

				<!-- Schemas: as cards, or the register's model as a diagram -->
				<div
					v-if="register"
					class="schemaViewSwitch"
					role="group"
					:aria-label="t('openregister', 'Schemas')">
					<NcButton
						:variant="schemaView === 'cards' ? 'primary' : 'secondary'"
						:aria-pressed="schemaView === 'cards' ? 'true' : 'false'"
						data-testid="schema-view-cards"
						@click="schemaView = 'cards'">
						{{ t('openregister', 'Cards') }}
					</NcButton>
					<NcButton
						:variant="schemaView === 'diagram' ? 'primary' : 'secondary'"
						:aria-pressed="schemaView === 'diagram' ? 'true' : 'false'"
						data-testid="schema-view-diagram"
						@click="schemaView = 'diagram'">
						{{ t('openregister', 'Diagram') }}
					</NcButton>
				</div>
				<NcButton
					v-if="register && !managingConfiguration"
					class="importFromProvider"
					data-testid="register-import-from-provider"
					@click="importFromProvider()">
					{{ t('openregister', 'Import from provider') }}
				</NcButton>
				<RegisterModelDiagram
					v-if="register && schemaView === 'diagram'"
					:registerId="register.id" />
				<div v-else-if="loadingSchemas" class="loadingContainer">
					<NcLoadingIcon :size="32" />
					<span>{{ t('openregister', 'Loading schemas…') }}</span>
				</div>
				<div v-else-if="!loadedSchemas?.length" class="emptyContainer">
					<NcEmptyContent :name="t('openregister', 'No schemas found')">
						<template #icon>
							<FolderOutline :size="48" />
						</template>
						<template #action>
							<NcButton
								v-if="!managingConfiguration"
								@click="showEditDialog = true">
								{{ t('openregister', 'Add schema') }}
							</NcButton>
						</template>
					</NcEmptyContent>
				</div>
				<div v-else class="cardGrid">
					<div
						v-for="schema in renderedSchemas"
						:key="schema.id"
						class="card">
						<div class="cardHeader">
							<h3>
								<FileCodeOutline :size="20" />
								{{ schema.title }}
								<span
									v-if="managingConfiguration"
									:title="
										t(
											'openregister',
											'Managed by configuration: {name}',
											{
												name: managingConfiguration.title,
											},
										)
									"
									class="managedBadge">
									<Database :size="16" />
									{{ t('openregister', 'Managed') }}
								</span>
							</h3>
							<NcActions :primary="true" menuName="Schema Actions">
								<template #icon>
									<DotsHorizontal :size="20" />
								</template>
								<NcActionButton
									closeAfterClick
									@click="viewObjects(schema)">
									<template #icon>
										<TableEye :size="20" />
									</template>
									{{ t('openregister', 'View objects') }}
								</NcActionButton>
								<NcActionButton
									v-if="!managingConfiguration"
									closeAfterClick
									@click="editSchema(schema)">
									<template #icon>
										<Pencil :size="20" />
									</template>
									{{ t('openregister', 'Edit schema') }}
								</NcActionButton>
							</NcActions>
						</div>
						<div class="statGrid">
							<div class="statItem">
								<span class="statLabel">{{
									t('openregister', 'Total objects')
								}}</span>
								<span class="statValue">{{
									schema.stats?.objects?.total || 0
								}}</span>
							</div>
							<div class="statItem">
								<span class="statLabel">{{
									t('openregister', 'Total size')
								}}</span>
								<span class="statValue">{{
									formatBytes(schema.stats?.objects?.size || 0)
								}}</span>
							</div>
						</div>
						<!-- The cards sit below the charts, mostly under the fold: each
						     pie is drawn when its card comes near the viewport. -->
						<WhenNearViewport class="schemaChart" height="200px">
							<Apexchart
								type="pie"
								height="200"
								:options="schemaPieOptions"
								:series="schemaPieSeries(schema)" />
						</WhenNearViewport>
					</div>
				</div>

				<!-- Changes: who edited the register, when and what (administrators only) -->
				<section v-if="isAdmin && register?.id" class="registerChanges">
					<h3>{{ t('openregister', 'Changes') }}</h3>
					<EntityChangesList kind="registers" :entityId="register.id" />
				</section>
			</template>
		</CnDetailPage>

		<EditRegisterFormDialog
			v-if="showEditDialog"
			:item="register"
			:afterSave="() => dashboardStore.fetchRegisters()"
			@close="showEditDialog = false" />
	</NcAppContent>
</template>

<script>
import { CnDetailGrid, CnDetailPage } from '@conduction/nextcloud-vue'
import { getCurrentUser } from '@nextcloud/auth'
import {
	NcActionButton,
	NcActions,
	NcAppContent,
	NcButton,
	NcEmptyContent,
	NcLoadingIcon,
} from '@nextcloud/vue'
import VueApexCharts from 'vue3-apexcharts'
import Database from 'vue-material-design-icons/Database.vue'
import DotsHorizontal from 'vue-material-design-icons/DotsHorizontal.vue'
import FileCodeOutline from 'vue-material-design-icons/FileCodeOutline.vue'
import FolderOutline from 'vue-material-design-icons/FolderOutline.vue'
import Pencil from 'vue-material-design-icons/Pencil.vue'
import TableEye from 'vue-material-design-icons/TableEye.vue'
import EntityChangesList from '../../components/audit/EntityChangesList.vue'
import WhenNearViewport from '../../components/shared/WhenNearViewport.vue'
import EditRegisterFormDialog from '../../modals/register/EditRegisterFormDialog.vue'
import DetailChartGrid from './DetailChartGrid.vue'
import RegisterModelDiagram from './RegisterModelDiagram.vue'
import { FIRST_BATCH, renderInBatches } from '../../services/renderInBatches.js'
import { findActiveRegister, isNumericId } from './activeRegister.js'
import {
	auditTrailChartOptions as auditTrailChartConfig,
	distributionChartOptions,
	sizeChartOptions as sizeChartConfig,
} from './detailChartOptions.js'
import { getTheme } from '@/services/getTheme.js'

export default {
	name: 'RegisterDetail',
	components: {
		EntityChangesList,
		EditRegisterFormDialog,
		NcAppContent,
		NcEmptyContent,
		NcLoadingIcon,
		NcActions,
		NcActionButton,
		NcButton,
		CnDetailGrid,
		CnDetailPage,
		DetailChartGrid,
		WhenNearViewport,
		RegisterModelDiagram,
		Apexchart: VueApexCharts,
		FileCodeOutline,
		FolderOutline,
		DotsHorizontal,
		Pencil,
		Database,
		TableEye,
	},

	props: {
		/**
		 * Documentation link for the Actions menu, from the manifest page's
		 * `config.documentationUrl` (CnPageRenderer forwards config as props).
		 */
		documentationUrl: {
			type: String,
			default: '',
		},
	},

	data() {
		return {
			loadedSchemas: [],
			// How many of loadedSchemas have a card mounted: they mount in batches.
			renderedSchemaCount: 0,
			loadingSchemas: false,
			managingConfiguration: null,
			showEditDialog: false,
			// True until mounted() has hydrated the register, so a deep link shows
			// the loading state instead of flashing "Register not found".
			hydrating: true,
			// Which rendering of the schemas shows: `cards` or `diagram`.
			schemaView: 'cards',
		}
	},

	computed: {
		/**
		 * The register's ID, UUID and slug; one it lacks is left out.
		 *
		 * @spec exclude UI display helper: lists the identifiers shown.
		 * @return {Array<{key: string, value: string}>} The rows.
		 */
		identifierItems() {
			return ['id', 'uuid', 'slug']
				.filter(
					(key) =>
						this.register?.[key] !== undefined
						&& this.register?.[key] !== null
						&& this.register[key] !== '',
				)
				.map((key) => ({ key, value: String(this.register[key]) }))
		},

		/**
		 * The schemas whose card is mounted so far (the cards mount in batches).
		 *
		 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-the-register-page-mounts-its-schema-cards-in-batches
		 * @return {Array<object>} The first renderedSchemaCount schemas.
		 */
		renderedSchemas() {
			return this.loadedSchemas.slice(0, this.renderedSchemaCount)
		},

		/**
		 * The options every schema's validity pie chart shares: built once
		 * (no reactive input), so the charts are never handed a new object.
		 *
		 * @spec openspec/specs/built-in-dashboards/spec.md
		 * @return {object} The chart options
		 */
		schemaPieOptions() {
			return this.getSchemaChartOptions()
		},

		/**
		 * Whether the signed-in user is an administrator: the edit history is theirs only.
		 *
		 * @spec openspec/changes/archive/2026-12-05-history-schema-and-settings-edits-audited/tasks.md#task-3-1
		 * @return {boolean}
		 */
		isAdmin() {
			return getCurrentUser()?.isAdmin === true
		},

		/**
		 * Resolve the active register from the dashboard store.
		 *
		 * @spec exclude UI plumbing — store lookup; register dashboard contract owned by built-in-dashboards.
		 * @return {object|undefined}
		 */
		register() {
			return findActiveRegister(this.$route)
		},

		/**
		 * The register's statistics table: the counts and sizes its dashboard
		 * entry carries (the same read that resolves the register), and its
		 * number of schemas. Null until the register is known.
		 *
		 * GET /api/registers/{id}/stats answers no numbers (the register and a
		 * "not yet implemented" message), so the table read from it showed zeros.
		 *
		 * @spec openspec/specs/built-in-dashboards/spec.md
		 * @return {object|null} `{objects, files, logs, schemas}`
		 */
		registerStats() {
			if (!this.register?.stats) {
				return null
			}
			return {
				...this.register.stats,
				schemas: (this.register.schemas || []).length,
			}
		},

		/**
		 * ApexCharts options for the audit-trail line chart.
		 *
		 * @spec exclude UI plumbing — chart config computed; dashboard contract owned by built-in-dashboards.
		 * @return {object}
		 */
		auditTrailChartOptions() {
			return auditTrailChartConfig(
				dashboardStore.chartData.auditTrailActions?.labels || [],
				getTheme(),
			)
		},

		/**
		 * ApexCharts options for the objects-by-schema pie chart.
		 *
		 * @spec exclude UI plumbing — chart config computed; dashboard contract owned by built-in-dashboards.
		 * @return {object}
		 */
		schemaChartOptions() {
			return distributionChartOptions(
				dashboardStore.chartData.objectsBySchema?.labels || [],
			)
		},

		/**
		 * ApexCharts options for the objects-by-size bar chart.
		 *
		 * @spec exclude UI plumbing — chart config computed; dashboard contract owned by built-in-dashboards.
		 * @return {object}
		 */
		sizeChartOptions() {
			return sizeChartConfig(
				dashboardStore.chartData.objectsBySize?.labels || [],
			)
		},
	},

	watch: {
		/**
		 * Mount the schema cards in batches whenever the schema list changes. A
		 * list that changes keeps at least the cards it had, so a refresh never
		 * takes cards away and puts them back.
		 *
		 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-the-register-page-mounts-its-schema-cards-in-batches
		 * @return {void}
		 */
		loadedSchemas() {
			this.stopSchemaBatches?.()
			this.stopSchemaBatches = renderInBatches({
				total: this.loadedSchemas.length,
				first: Math.max(this.renderedSchemaCount, FIRST_BATCH),
				onCount: (count) => {
					this.renderedSchemaCount = count
				},
			})
		},

		register: {
			/**
			 * Reload schemas + managing configuration when the register changes.
			 *
			 * @spec exclude UI plumbing — watcher delegating to loaders; dashboard contract owned by built-in-dashboards.
			 * @return {void}
			 */
			handler() {
				// Reload schemas and check configuration when register changes
				this.loadSchemas()
				this.checkManagingConfiguration()
			},

			deep: true,
		},
	},

	/**
	 * Stop mounting schema cards when the page goes away.
	 *
	 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-the-register-page-mounts-its-schema-cards-in-batches
	 * @return {void}
	 */
	beforeUnmount() {
		this.stopSchemaBatches?.()
	},

	/**
	 * Fetch register/dashboard data and stats on mount.
	 *
	 * @spec exclude UI plumbing — lifecycle hook delegating to store loaders; dashboard contract owned by built-in-dashboards.
	 * @return {Promise<void>}
	 */
	async mounted() {
		// The active register normally reaches the store from RegistersIndex before
		// it navigates here. A deep link or page refresh has no such hand-off, so
		// seed the store from the `:id` route param — without this the page bounced
		// straight back to /registers.
		const routeId = this.$route.params.id
		if (
			routeId
			&& String(registerStore.getRegisterItem?.id || '') !== String(routeId)
		) {
			registerStore.setRegisterItem({ id: routeId })
		}

		if (!registerStore.getRegisterItem?.id) {
			// No id in the route and none in the store — nothing to render.
			this.hydrating = false
			this.$router.push('/registers')
			return
		}

		// If we have a register ID but no data, fetch the register first: the
		// charts, stats and schemas below need its real id.
		let chartsWanted = !this.register || !hasLoadedCharts(dashboardStore)
		// A numeric seed already IS the id the chart reads send, so they go
		// out beside the register read instead of after it. A slug or uuid
		// seed still waits for the register to resolve to its id.
		let early = null
		if (
			!this.register
			&& isNumericId(registerStore.getRegisterItem?.id)
			&& chartsWanted
		) {
			early = dashboardStore.fetchAllChartData()
			chartsWanted = false
		}
		if (!this.register) {
			try {
				await dashboardStore.fetchRegisters()
			} catch (error) {
				// Stay on the page: CnDetailPage surfaces dashboardStore.error with a
				// "Back to registers" action, which beats a silent redirect.
				console.error('Failed to fetch register details:', error)
				chartsWanted = false
			}
		}
		// PROMOTE THE SEED TO THE REAL REGISTER once one resolves. The seed above
		// holds whatever the route said, and a cross-app link says the SLUG,
		// because the numeric id differs per instance. Everything below this line
		// reads `getRegisterItem.id` and hands it on: the chart reads to the
		// dashboard endpoints, `viewObjects()` into `/tables?register=`. Leaving the
		// slug in the store makes each of those a separate question about whether
		// that particular consumer resolves one, and `/tables` does not.
		if (
			this.register?.id
			&& String(registerStore.getRegisterItem?.id) !== String(this.register.id)
		) {
			registerStore.setRegisterItem(this.register)
		}

		this.hydrating = false

		// The charts (when not loaded yet; each chart read logs its own
		// failure) and the schemas read only the resolved register, not each
		// other: they go out together instead of one wave after another. The
		// statistics table needs no read of its own: the register's dashboard
		// entry carries its numbers.
		await Promise.all([
			early,
			chartsWanted ? dashboardStore.fetchAllChartData() : null,
			(async () => {
				await this.loadSchemas()
				await this.checkManagingConfiguration()
			})(),
		])
	},

	methods: {
		/**
		 * The values of a schema's validity pie chart: valid, invalid, deleted
		 * and locked objects. The same array while the values stay the same:
		 * the chart redraws its whole SVG whenever it is handed a new array
		 * (its watcher is deep), and the template asks for the series on every
		 * render of this page, so a fresh array each time redrew every schema's
		 * chart on every unrelated re-render.
		 *
		 * @spec openspec/specs/built-in-dashboards/spec.md
		 * @param {object} schema - schema row
		 * @return {Array<number>} The series
		 */
		schemaPieSeries(schema) {
			const objects = schema.stats?.objects || {}
			const series = [
				objects.valid || 0,
				objects.invalid || 0,
				objects.deleted || 0,
				objects.locked || 0,
			]
			this.pieSeriesCache = this.pieSeriesCache || new Map()
			const key = schema.id ?? schema.uuid
			const kept = this.pieSeriesCache.get(key)
			if (kept && kept.every((value, index) => value === series[index])) {
				return kept
			}
			this.pieSeriesCache.set(key, series)
			return series
		},

		/**
		 * ApexCharts options for a per-schema validity pie chart. Built once
		 * per page as the `schemaPieOptions` computed, so every chart keeps
		 * one options object: a new one each render made the charts redraw.
		 * Not animated: an animated chart redraws on every animation frame.
		 *
		 * @spec exclude UI plumbing — chart config builder; dashboard contract owned by built-in-dashboards.
		 * @return {object}
		 */
		getSchemaChartOptions() {
			return {
				chart: {
					type: 'pie',
					animations: { enabled: false },
				},

				labels: ['Valid', 'Invalid', 'Deleted', 'Locked'],
				legend: {
					position: 'bottom',
					fontSize: '14px',
				},

				colors: ['#41B883', '#E46651', '#00D8FF', '#DD6B20'],
				tooltip: {
					y: {
						/**
						 * Format a chart tooltip value as an object count.
						 *
						 * @spec exclude UI plumbing — inline chart tooltip formatter, no observable contract.
						 * @param {number} val - data point value
						 * @return {string}
						 */
						formatter(val) {
							return val + ' objects'
						},
					},
				},
			}
		},

		/**
		 * Open the edit-schema modal for a schema row.
		 *
		 * @spec exclude UI plumbing — store-set + modal dispatch.
		 * @param {object} schema - schema row
		 * @return {void}
		 */
		editSchema(schema) {
			schemaStore.setSchemaItem(schema)
			navigationStore.setModal('editSchema')
		},

		/**
		 * Open the import wizard with this register preselected and locked.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 * @return {void}
		 */
		importFromProvider() {
			navigationStore.setTransferData({ lockedRegister: this.register.id })
			navigationStore.setModal('importSchemaWizard')
		},

		/**
		 * Drill into this register's objects for the given schema by deep-linking
		 * to the search/tables view with both ids preselected. The SearchSideBar
		 * reads `?register=&schema=` and runs the search automatically.
		 *
		 * @spec exclude UI plumbing — router navigation to the pre-filtered tables view.
		 * @param {object} schema - schema row
		 * @return {void}
		 */
		viewObjects(schema) {
			const registerId = registerStore.getRegisterItem?.id
			if (!registerId || !schema?.id) {
				return
			}
			this.$router
				.push({
					path: '/tables',
					query: {
						register: String(registerId),
						schema: String(schema.id),
					},
				})
				.catch(() => {})
		},

		/**
		 * Normalise one schema for the cards.
		 *
		 * @spec exclude UI plumbing — shape fix-up for local schema cards; schema contract owned elsewhere.
		 * @param {object} schema - schema payload, hydrated or fetched
		 * @return {object} the schema, with `properties` guaranteed to be an object
		 */
		normalizeSchema(schema) {
			// The backend returns `properties: []` instead of `{}` for a schema with
			// none. Copy rather than mutate — hydrated entries belong to the store.
			if (Array.isArray(schema?.properties)) {
				return { ...schema, properties: {} }
			}
			return schema
		},

		/**
		 * Load full schema details for the register's schemas.
		 *
		 * @spec exclude UI plumbing — parallel fetch hydrating local schema cards; schema contract owned elsewhere.
		 * @return {Promise<void>}
		 */
		async loadSchemas() {
			const schemas = this.register?.schemas
			if (!Array.isArray(schemas) || schemas.length === 0) {
				this.loadedSchemas = []
				return
			}

			// When the register already carries every schema as an object there is
			// nothing to fetch: take them as they are, without the loading state.
			// Showing it for that one tick swapped the card grid for the spinner
			// and back, so every schema card (and its chart) was built anew.
			if (
				schemas.every(
					(schema) => schema !== null && typeof schema === 'object',
				)
			) {
				this.loadedSchemas = schemas.map((schema) =>
					this.normalizeSchema(schema),
				)
				return
			}

			this.loadingSchemas = true
			try {
				// The dashboard endpoint replaces register.schemas with full schema
				// objects that also carry the per-schema `stats` the cards render and
				// GET /api/schemas/{id} does not return — so use those as they are.
				// Only bare ids need fetching (stringifying an object gave us
				// /api/schemas/[object Object]).
				const promises = schemas.map(async (schema) => {
					if (schema !== null && typeof schema === 'object') {
						return this.normalizeSchema(schema)
					}
					try {
						const response = await fetch(
							`/index.php/apps/openregister/api/v1/schemas/${schema}`,
						)
						if (response.ok) {
							return this.normalizeSchema(await response.json())
						}
						return null
					} catch (error) {
						console.error(`Failed to load schema ${schema}:`, error)
						return null
					}
				})

				const loaded = await Promise.all(promises)
				this.loadedSchemas = loaded.filter(Boolean) // Remove null entries
			} catch (error) {
				console.error('Error loading schemas:', error)
				this.loadedSchemas = []
			} finally {
				this.loadingSchemas = false
			}
		},

		/**
		 * Check if this register is managed by a configuration
		 *
		 * @spec exclude UI plumbing — scans local configuration list to set a managed badge.
		 * @return {Promise<void>}
		 */
		async checkManagingConfiguration() {
			if (!this.register?.id) {
				this.managingConfiguration = null
				return
			}

			try {
				// Check all configurations to see if any manages this register
				const configurations = configurationStore.configurationList || []
				for (const config of configurations) {
					if (
						config.registers
						&& Array.isArray(config.registers)
						&& config.registers.includes(this.register.id)
					) {
						this.managingConfiguration = config
						return
					}
				}
				this.managingConfiguration = null
			} catch (error) {
				console.error('Error checking managing configuration:', error)
				this.managingConfiguration = null
			}
		},
	},
}
</script>

<style lang="scss" scoped>
@use '../../styles/views.scss' as *;

.registerIdentifiers {
	margin-bottom: 16px;

	&__value {
		display: inline-flex;
		align-items: center;
		gap: 8px;
	}
}

.schemaViewSwitch {
	display: flex;
	gap: 8px;
	margin-top: 16px;
}

.loadingContainer {
	display: flex;
	align-items: center;
	gap: 10px;
	color: var(--color-text-maxcontrast);
	justify-content: center;
	padding-block: 40px;
}

.chartGrid {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(330px, 1fr));
	gap: 20px;
	padding: 20px;
}

.cardGrid {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
	gap: 20px;
}

.card {
	background: var(--color-main-background);
	border-radius: 8px;
	padding: 20px;
	box-shadow: 0 2px 8px var(--color-box-shadow);
	border: 1px solid var(--color-border);
}

.managedBadge {
	display: inline-flex;
	align-items: center;
	gap: 4px;
	padding: 4px 8px;
	background: var(--color-primary-element-light);
	color: var(--color-primary-element-text);
	border-radius: 12px;
	font-size: 0.75rem;
	font-weight: 600;
	margin-left: 8px;
	vertical-align: middle;
}

.cardHeader {
	display: flex;
	align-items: center;
	justify-content: space-between;
	margin-bottom: 16px;

	h3 {
		display: flex;
		align-items: center;
		gap: 8px;
		margin: 0;
		font-size: 1.1em;
	}
}

.statGrid {
	display: grid;
	grid-template-columns: repeat(2, 1fr);
	gap: 12px;
	margin-bottom: 16px;
}

.statItem {
	display: flex;
	flex-direction: column;
	gap: 4px;
}

.statLabel {
	color: var(--color-text-maxcontrast);
	font-size: 0.9em;
}

.statValue {
	font-size: 1.1em;
	font-weight: 600;
}

@include media-screen-and-max-width-1024px;

.schemaChart {
	margin-top: 16px;
}
</style>
