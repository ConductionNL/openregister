<script setup>
import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import formatBytes from '../../services/formatBytes.js'
import { hasLoadedCharts } from '../../store/modules/dashboardLoaded.js'
import { dashboardStore, navigationStore, schemaStore } from '../../store/store.js'
import { isNumericId } from '../register/activeRegister.js'
</script>

<template>
	<NcAppContent>
		<!-- Loading and error states -->
		<div v-if="dashboardStore.loading" class="error">
			<NcEmptyContent
				:name="t('openregister', 'Loading…')"
				:description="t('openregister', 'Loading schema statistics…')">
				<template #icon>
					<NcLoadingIcon :size="64" />
				</template>
			</NcEmptyContent>
		</div>
		<div v-else-if="dashboardStore.error" class="error">
			<NcEmptyContent
				:name="t('openregister', 'Error')"
				:description="dashboardStore.error">
				<template #icon>
					<AlertCircle :size="64" />
				</template>
			</NcEmptyContent>
		</div>
		<div v-else>
			<span class="pageHeaderContainer">
				<h2 class="pageHeader">
					{{ schemaStore.schemaItem.title }}
				</h2>
				<div class="headerActionsContainer">
					<NcActions :primary="true" menuName="Actions">
						<template #icon>
							<DotsHorizontal :size="20" />
						</template>
						<NcActionButton closeAfterClick @click="openEditor(false)">
							<template #icon>
								<Pencil :size="20" />
							</template>
							{{ t('openregister', 'Edit') }}
						</NcActionButton>
						<NcActionButton
							closeAfterClick
							data-testid="edit-schema-as-draft"
							@click="openEditor(true)">
							<template #icon>
								<FileDocumentEditOutline :size="20" />
							</template>
							{{ t('openregister', 'Edit as draft') }}
						</NcActionButton>
						<NcActionButton
							closeAfterClick
							data-testid="add-schema-property"
							@click="
								() => {
									schemaStore.setSchemaPropertyKey(null)
									navigationStore.setModal('editSchemaProperty')
								}
							">
							<template #icon>
								<PlusCircleOutline />
							</template>
							{{ t('openregister', 'Add property') }}
						</NcActionButton>
						<NcActionButton
							closeAfterClick
							@click="navigationStore.setModal('uploadSchema')">
							<template #icon>
								<Upload :size="20" />
							</template>
							{{ t('openregister', 'Upload') }}
						</NcActionButton>
						<NcActionButton
							closeAfterClick
							@click="
								schemaStore.downloadSchema(schemaStore.schemaItem)
							">
							<template #icon>
								<Download :size="20" />
							</template>
							{{ t('openregister', 'Download') }}
						</NcActionButton>
						<NcActionButton
							closeAfterClick
							@click="navigationStore.setDialog('deleteSchema')">
							<template #icon>
								<TrashCanOutline :size="20" />
							</template>
							{{ t('openregister', 'Delete') }}
						</NcActionButton>
					</NcActions>
				</div>
			</span>

			<!-- A pending draft: records use the published schema until it is published. -->
			<SchemaDraftBar
				:schema="schemaStore.schemaItem"
				@editDraft="openEditor(true)" />

			<!-- Tab navigation -->
			<div class="schemaTabNav">
				<button
					class="tabButton"
					:class="[{ active: activeTab === 'dashboard' }]"
					@click="activeTab = 'dashboard'">
					<ChartBox :size="16" />
					{{ t('openregister', 'Dashboard') }}
				</button>
				<button
					class="tabButton"
					:class="[{ active: activeTab === 'calendar' }]"
					@click="activeTab = 'calendar'">
					<CalendarMonth :size="16" />
					{{ t('openregister', 'Calendar') }}
				</button>
				<button
					class="tabButton"
					:class="[{ active: activeTab === 'workflows' }]"
					@click="activeTab = 'workflows'">
					<Cog :size="16" />
					{{ t('openregister', 'Workflows') }}
				</button>
				<button
					class="tabButton"
					:class="[{ active: activeTab === 'rules' }]"
					@click="activeTab = 'rules'">
					<Gavel :size="16" />
					{{ t('openregister', 'Rules') }}
				</button>
				<button
					class="tabButton"
					:class="[{ active: activeTab === 'rights' }]"
					@click="activeTab = 'rights'">
					<ShieldAccount :size="16" />
					{{ t('openregister', 'Rights') }}
				</button>
				<button
					v-if="isAdmin"
					class="tabButton"
					:class="[{ active: activeTab === 'changes' }]"
					@click="activeTab = 'changes'">
					<History :size="16" />
					{{ t('openregister', 'Changes') }}
				</button>
				<button
					class="tabButton"
					:class="[{ active: activeTab === 'indexes' }]"
					@click="activeTab = 'indexes'">
					<TableKey :size="16" />
					{{ t('openregister', 'Indexes') }}
				</button>
				<button
					class="tabButton"
					:class="[{ active: activeTab === 'migrations' }]"
					data-test="schema-tab-migrations"
					@click="activeTab = 'migrations'">
					<RenameOutline :size="16" />
					{{ t('openregister', 'Migrations') }}
				</button>
			</div>

			<!-- Calendar Provider Tab -->
			<CalendarProviderTab
				v-if="activeTab === 'calendar'"
				:schema="schemaStore.schemaItem" />

			<!-- Workflows Tab — execution history, scheduled workflows, approval chains -->
			<SchemaWorkflowTab
				v-if="activeTab === 'workflows'"
				:schema="schemaStore.schemaItem" />

			<!-- Rules Tab: everything that runs on a save, in the order it runs -->
			<SchemaRulesTab
				v-if="activeTab === 'rules'"
				:schema="schemaStore.schemaItem" />

			<!-- Rights Tab: the department by role matrix and its per-user preview -->
			<SchemaRightsTab
				v-if="activeTab === 'rights'"
				:schema="schemaStore.schemaItem" />

			<!-- Changes Tab: who edited the schema, when and what (administrators only) -->
			<EntityChangesList
				v-if="activeTab === 'changes' && isAdmin"
				kind="schemas"
				:entityId="schemaStore.schemaItem.id" />

			<!-- Indexes Tab: the database indexes on the schema's tables and the field setting behind each -->
			<SchemaIndexesTab
				v-if="activeTab === 'indexes'"
				:schema="schemaStore.schemaItem" />

			<!-- Migrations Tab: rename a field or the record type, preview, run and roll back -->
			<SchemaMigrationsTab
				v-if="activeTab === 'migrations'"
				:schema="schemaStore.schemaItem"
				@renamed="
					schemaStore.getSchema(schemaStore.schemaItem.id, {
						setItem: true,
					})
				" />

			<!-- Dashboard Tab (original content) -->
			<div v-show="activeTab === 'dashboard'" class="dashboardContent">
				<span>{{ schemaStore.schemaItem.description }}</span>

				<!-- Catalogue description (OrSchema board: the Catalogue card) -->
				<section class="catalogueCard" data-testid="schema-catalogue-card">
					<div class="catalogueCardHead">
						<h3>{{ t('openregister', 'Catalogue') }}</h3>
						<NcButton
							variant="tertiary"
							data-testid="schema-catalogue-edit"
							@click="openEditor(false)">
							{{ t('openregister', 'Edit') }}
						</NcButton>
					</div>
					<dl class="catalogueCardList">
						<template
							v-for="row in catalogueRowsOf(schemaStore.schemaItem)"
							:key="row.key">
							<dt>{{ row.label }}</dt>
							<dd :data-testid="`schema-catalogue-${row.key}`">
								{{ row.value || '-' }}
							</dd>
						</template>
					</dl>
				</section>

				<!-- Source of an imported schema (OrSchemaSource board) -->
				<SchemaSourceCard :schema="schemaStore.schemaItem" />

				<!-- Schema Statistics -->
				<div v-if="schemaStats" class="statsContainer">
					<h3>{{ t('openregister', 'Schema statistics') }}</h3>
					<table class="statisticsTable schemaStats">
						<thead>
							<tr>
								<th scope="col">
									{{ t('openregister', 'Type') }}
								</th>
								<th scope="col">
									{{ t('openregister', 'Total') }}
								</th>
								<th scope="col">
									{{ t('openregister', 'Size') }}
								</th>
							</tr>
						</thead>
						<tbody>
							<tr>
								<td>{{ t('openregister', 'Objects') }}</td>
								<td>{{ schemaStats.objects?.total || 0 }}</td>
								<td>
									{{ formatBytes(schemaStats.objects?.size || 0) }}
								</td>
							</tr>
							<tr class="subRow">
								<td class="indented">
									{{ t('openregister', 'Invalid') }}
								</td>
								<td>{{ schemaStats.objects?.invalid || 0 }}</td>
								<td>-</td>
							</tr>
							<tr class="subRow">
								<td class="indented">
									{{ t('openregister', 'Deleted') }}
								</td>
								<td>{{ schemaStats.objects?.deleted || 0 }}</td>
								<td>-</td>
							</tr>
							<tr>
								<td>{{ t('openregister', 'Files') }}</td>
								<td>{{ schemaStats.files?.total || 0 }}</td>
								<td>
									{{ formatBytes(schemaStats.files?.size || 0) }}
								</td>
							</tr>
							<tr>
								<td>{{ t('openregister', 'Logs') }}</td>
								<td>{{ schemaStats.logs?.total || 0 }}</td>
								<td>
									{{ formatBytes(schemaStats.logs?.size || 0) }}
								</td>
							</tr>
							<tr>
								<td>{{ t('openregister', 'Registers') }}</td>
								<td>{{ schemaStats.registers || 0 }}</td>
								<td>-</td>
							</tr>
						</tbody>
					</table>
				</div>

				<DetailChartGrid
					:chartData="dashboardStore.chartData"
					distributionKey="objectsByRegister"
					distributionTitle="Objects by register"
					:auditOptions="auditTrailChartOptions"
					:distributionOptions="registerChartOptions"
					:sizeOptions="sizeChartOptions" />
			</div>
		</div>
	</NcAppContent>
</template>

<script>
import { getCurrentUser } from '@nextcloud/auth'
import {
	NcActionButton,
	NcActions,
	NcAppContent,
	NcButton,
	NcEmptyContent,
	NcLoadingIcon,
} from '@nextcloud/vue'
import AlertCircle from 'vue-material-design-icons/AlertCircle.vue'
import CalendarMonth from 'vue-material-design-icons/CalendarMonth.vue'
import ChartBox from 'vue-material-design-icons/ChartBox.vue'
import Cog from 'vue-material-design-icons/Cog.vue'
import DotsHorizontal from 'vue-material-design-icons/DotsHorizontal.vue'
import Download from 'vue-material-design-icons/Download.vue'
import FileDocumentEditOutline from 'vue-material-design-icons/FileDocumentEditOutline.vue'
import Gavel from 'vue-material-design-icons/Gavel.vue'
import History from 'vue-material-design-icons/History.vue'
import Pencil from 'vue-material-design-icons/Pencil.vue'
import PlusCircleOutline from 'vue-material-design-icons/PlusCircleOutline.vue'
import RenameOutline from 'vue-material-design-icons/RenameOutline.vue'
import ShieldAccount from 'vue-material-design-icons/ShieldAccount.vue'
import TableKey from 'vue-material-design-icons/TableKey.vue'
import TrashCanOutline from 'vue-material-design-icons/TrashCanOutline.vue'
import Upload from 'vue-material-design-icons/Upload.vue'
import EntityChangesList from '../../components/audit/EntityChangesList.vue'
import SchemaDraftBar from '../../components/schema/SchemaDraftBar.vue'
import SchemaSourceCard from '../../components/schema/SchemaSourceCard.vue'
import DetailChartGrid from '../register/DetailChartGrid.vue'
import SchemaWorkflowTab from '../schemas/SchemaWorkflowTab.vue'
import CalendarProviderTab from './CalendarProviderTab.vue'
import SchemaIndexesTab from './SchemaIndexesTab.vue'
import SchemaMigrationsTab from './SchemaMigrationsTab.vue'
import SchemaRightsTab from './SchemaRightsTab.vue'
import SchemaRulesTab from './SchemaRulesTab.vue'
import { catalogueRows } from '../../services/schemaCatalogue.js'
import {
	auditTrailChartOptions as auditTrailChartConfig,
	distributionChartOptions,
	sizeChartOptions as sizeChartConfig,
} from '../register/detailChartOptions.js'

/**
 * The identifiers a schema answers to: its id, uuid and slug, as strings.
 *
 * @param {object|null|undefined} schema The schema
 * @return {Array<string>} The identifiers it has
 */
function identifiersOf(schema) {
	return [schema?.id, schema?.uuid, schema?.slug]
		.filter((value) => value !== undefined && value !== null)
		.map(String)
}

/**
 * The answer of a stats read: the one already in flight, else a fresh read of
 * the schema on show. A failure is logged and handed back.
 *
 * @param {Promise<object>|null} pending A stats read already in flight, or null
 * @return {Promise<{stats?: object, error?: Error}>} The stats, or the error
 */
async function readSchemaStats(pending) {
	try {
		return {
			stats: await (pending
				?? schemaStore.getSchemaStats(schemaStore.schemaItem.id)),
		}
	} catch (error) {
		console.error('Error loading schema stats:', error)
		return { error }
	}
}

export default {
	name: 'SchemaDetails',
	components: {
		SchemaSourceCard,
		NcActions,
		NcActionButton,
		NcAppContent,
		NcButton,
		NcEmptyContent,
		NcLoadingIcon,
		DetailChartGrid,
		DotsHorizontal,
		Pencil,
		TrashCanOutline,
		PlusCircleOutline,
		Download,
		FileDocumentEditOutline,
		Upload,
		AlertCircle,
		CalendarMonth,
		ChartBox,
		Cog,
		Gavel,
		History,
		ShieldAccount,
		TableKey,
		RenameOutline,
		CalendarProviderTab,
		SchemaWorkflowTab,
		SchemaRulesTab,
		SchemaRightsTab,
		SchemaIndexesTab,
		SchemaMigrationsTab,
		SchemaDraftBar,
		EntityChangesList,
	},

	data() {
		return {
			activeTab: 'dashboard',
			schemaStats: null,
			statsLoading: false,
			statsError: null,
		}
	},

	computed: {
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
		 * Chart options for the Audit Trail Actions chart
		 *
		 * @spec exclude UI plumbing — static chart configuration for display
		 * @return {object}
		 */
		auditTrailChartOptions() {
			return auditTrailChartConfig(
				dashboardStore.chartData?.auditTrailActions?.labels || [],
				'light',
			)
		},

		/**
		 * Chart options for the Objects by Register chart
		 *
		 * @spec exclude UI plumbing — static chart configuration for display
		 * @return {object}
		 */
		registerChartOptions() {
			return distributionChartOptions(
				dashboardStore.chartData?.objectsByRegister?.labels || [],
			)
		},

		/**
		 * Chart options for the Objects by Size Distribution chart
		 *
		 * @spec exclude UI plumbing — static chart configuration for display
		 * @return {object}
		 */
		sizeChartOptions() {
			return sizeChartConfig(
				dashboardStore.chartData?.objectsBySize?.labels || [],
			)
		},
	},

	/**
	 * Lifecycle hook: load the schema the URL names, then chart data and schema stats.
	 *
	 * @spec exclude UI plumbing — view-mount data fetch for display only
	 * @return {Promise<void>}
	 */
	async mounted() {
		// Opened by URL with a numeric id the store does not hold yet: that id
		// IS what the stats and chart reads send, so they go out beside the
		// schema read instead of after it (as RegisterDetail does for its
		// charts). A slug or uuid still waits for the schema to resolve.
		const early = this.readsBesideTheSchema()
		await this.loadRouteSchema()

		const earlyHolds = this.settleEarlyReads(early)

		// The charts (unless one is loaded already: the store starts with
		// every chart key present and null, so a key count cannot tell, and
		// the app's dashboard watcher refreshes only charts that are loaded)
		// and the schema stats read only the schema, not each other: they go
		// out together instead of one wave after the other.
		await Promise.all([
			this.chartsAfterTheSchema(early, earlyHolds),
			this.statsAfterTheSchema(early, earlyHolds),
		])
	},

	methods: {
		/**
		 * The schema's catalogue description as label and value rows (OrSchema board).
		 *
		 * @spec openspec/changes/archive/2026-12-05-modelling-type-catalogue-metadata/tasks.md#4.2
		 */
		catalogueRowsOf: catalogueRows,

		/**
		 * Load the schema the `:id` route names when the store holds another one or none.
		 *
		 * The schema list hands the active schema to the store before it
		 * navigates here. A deep link, a reload or a bookmark has no such
		 * hand-off, and every tab reads its schema from the store, so the page
		 * rendered empty: no title, a property form on a schema that was not
		 * there, and a Rights tab offering to declare a matrix the schema already
		 * has. The route id may be the schema's id, uuid or slug; a store already
		 * holding that schema is left as it is. A schema that cannot be read
		 * leaves the page as it was and says why where the statistics would be.
		 *
		 * @spec openspec/specs/entity-management-modals/spec.md#requirement-a-schemas-fields-are-built-in-a-form-req-msr-004
		 * @spec openspec/specs/rbac-scopes/spec.md#requirement-an-admin-edits-the-matrix-as-a-grid-with-a-per-user-preview
		 * @return {Promise<void>}
		 */
		async loadRouteSchema() {
			const routeId = this.$route?.params?.id
			if (
				!routeId
				|| identifiersOf(schemaStore.schemaItem).includes(String(routeId))
			) {
				return
			}
			try {
				await schemaStore.getSchema(routeId, { setItem: true })
			} catch (error) {
				// Without the schema its statistics cannot load either; say why there.
				this.statsError = error.message
			}
		},

		/**
		 * Open the schema editor, publishing directly or saving to the draft.
		 *
		 * @param {boolean} asDraft - True to save the edit as the schema's draft
		 * @spec openspec/specs/runtime-schema-api/spec.md#requirement-req-sdraft-001-a-schema-edit-can-be-held-as-a-draft-until-it-is-published
		 */
		openEditor(asDraft) {
			schemaStore.setDraftMode(asDraft)
			navigationStore.setModal('editSchema')
		},

		/**
		 * Start the stats and chart reads of the schema the route names by a
		 * numeric id, when the store holds another schema or none.
		 *
		 * @spec openspec/specs/built-in-dashboards/spec.md
		 * @return {{id: string, stats: Promise<object>, charts: Promise<void>|null}|null} The reads, or null
		 */
		readsBesideTheSchema() {
			const routeId = this.$route?.params?.id
			if (
				!isNumericId(routeId)
				|| String(schemaStore.schemaItem?.id ?? '') === String(routeId)
			) {
				return null
			}
			const id = Number(routeId)
			return {
				id: String(routeId),
				stats: Promise.resolve(schemaStore.getSchemaStats(id)),
				charts: this.earlyChartRead(id),
			}
		},

		/**
		 * The chart read for a schema sent beside the schema read, unless charts are loaded.
		 *
		 * @spec openspec/specs/built-in-dashboards/spec.md
		 * @param {number} id The schema id
		 * @return {Promise<void>|null} The chart read
		 */
		earlyChartRead(id) {
			if (hasLoadedCharts(dashboardStore)) return null
			return Promise.resolve(
				dashboardStore.fetchAllChartData({ schemaId: id }),
			)
		},

		/**
		 * Whether the early reads were for the schema now on show. When the route
		 * named another schema than the one on show (a failed read keeps the page
		 * as it was), its early stats are dropped.
		 *
		 * @spec openspec/specs/built-in-dashboards/spec.md
		 * @param {object|null} early The reads sent beside the schema read
		 * @return {boolean} True when they can be used
		 */
		settleEarlyReads(early) {
			if (early === null) return false
			const holds = String(schemaStore.schemaItem?.id) === String(early.id)
			if (!holds) early.stats.catch(() => {})
			return holds
		},

		/**
		 * The stats read the page waits for once its schema is known: the early
		 * read when it was for that schema, else a fresh one; none without a schema.
		 *
		 * @spec openspec/specs/built-in-dashboards/spec.md
		 * @param {object|null} early The reads sent beside the schema read
		 * @param {boolean} earlyHolds Whether they were for the schema on show
		 * @return {Promise<void>|null} The stats read
		 */
		statsAfterTheSchema(early, earlyHolds) {
			if (!schemaStore.schemaItem?.id) return null
			return this.loadSchemaStats(earlyHolds ? early.stats : null)
		},

		/**
		 * The chart read the page waits for once its schema is known: the early
		 * read when it was for that schema, else a read for the schema on show
		 * (unless charts are loaded already).
		 *
		 * @spec openspec/specs/built-in-dashboards/spec.md
		 * @param {object|null} early The reads sent beside the schema read
		 * @param {boolean} earlyHolds Whether they were for the schema on show
		 * @return {Promise<void>|null} The chart read
		 */
		chartsAfterTheSchema(early, earlyHolds) {
			if (early !== null && early.charts !== null) {
				// Charts read for another schema are read again for this one,
				// after the early answer has landed, so it cannot overwrite them.
				return earlyHolds
					? early.charts
					: early.charts
							.catch(() => {})
							.then(() => dashboardStore.fetchAllChartData())
			}
			return hasLoadedCharts(dashboardStore)
				? null
				: dashboardStore.fetchAllChartData()
		},

		/**
		 * Load schema statistics from the dedicated stats endpoint, or take the
		 * answer of a stats read already sent for this schema.
		 *
		 * @spec openspec/specs/built-in-dashboards/spec.md
		 * @param {Promise<object>|null} [pending] A stats read already in flight for the schema on show
		 * @return {Promise<void>}
		 */
		async loadSchemaStats(pending = null) {
			if (!schemaStore.schemaItem?.id) {
				return
			}

			this.statsLoading = true
			this.statsError = null
			const { stats, error } = await readSchemaStats(pending)
			if (error) {
				this.statsError = error.message
			} else {
				this.schemaStats = stats
			}
			this.statsLoading = false
		},

		/**
		 * Set the active property for editing
		 *
		 * @param {string|null} key - The key to process
		 * @spec openspec/specs/entity-management-modals/spec.md#requirement-a-schemas-fields-are-built-in-a-form-req-msr-004
		 * @return {void}
		 */
		setActiveProperty(key) {
			if (
				JSON.stringify(schemaStore.schemaPropertyKey) === JSON.stringify(key)
			) {
				schemaStore.setSchemaPropertyKey(null)
			} else {
				schemaStore.setSchemaPropertyKey(key)
			}
		},
	},
}
</script>

<style lang="scss" scoped>
@use '../../styles/views.scss' as *;

.pageHeaderContainer {
	display: flex;
	align-items: center;
	justify-content: space-between;
	padding: 0;
}

.dashboardContent {
	margin-inline: auto;
	max-width: 1200px;
	padding-block: 20px;
	padding-inline: 20px;
}

.chartGrid {
	display: grid;
	grid-template-columns: repeat(2, 1fr);
	gap: 20px;
	padding: 20px;
}

@include media-screen-and-max-width-1024px;

.catalogueCard {
	margin: 16px 0;
	padding: 12px 16px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
}

.catalogueCardHead {
	display: flex;
	align-items: center;
	justify-content: space-between;
}

.catalogueCardList {
	display: grid;
	grid-template-columns: max-content 1fr;
	gap: 4px 16px;
	margin: 0;
}

.catalogueCardList dt {
	color: var(--color-text-maxcontrast);
	text-align: start;
	padding: 0;
}

.catalogueCardList dd {
	margin: 0;
	padding: 0;
}

.statsContainer {
	margin-bottom: 30px;

	h3 {
		margin-bottom: 15px;
		color: var(--color-main-text);
	}
}

.schemaTabNav {
	display: flex;
	gap: 0;
	border-bottom: 2px solid var(--color-border);
	margin-inline: 20px;
	margin-bottom: 0;

	.tabButton {
		display: flex;
		align-items: center;
		gap: 6px;
		padding: 10px 16px;
		background: none;
		border: none;
		border-bottom: 2px solid transparent;
		margin-bottom: -2px;
		cursor: pointer;
		color: var(--color-text-maxcontrast);
		font-size: 14px;
		font-weight: 500;
		transition:
			color 0.15s,
			border-color 0.15s;

		&:hover {
			color: var(--color-main-text);
		}

		&.active {
			color: var(--color-primary);
			border-bottom-color: var(--color-primary);
		}
	}
}

@media (prefers-reduced-motion: reduce) {
	.schemaTabNav .tabButton {
		transition: none;
	}
}
</style>
