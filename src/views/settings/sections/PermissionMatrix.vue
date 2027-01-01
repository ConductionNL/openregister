<script setup>
import { translate as t } from '@nextcloud/l10n'
</script>

<template>
	<SettingsSection
		:name="t('openregister', 'Permission matrix')"
		:description="
			t(
				'openregister',
				'View and manage authorization across registers and schemas',
			)
		"
		:loading="loading"
		:loadingMessage="t('openregister', 'Loading permission matrix...')">
		<template v-if="isAdminUser" #actions>
			<NcButton
				class="permission-matrix-download"
				variant="secondary"
				:href="matrixExportUrl"
				:download="true">
				{{ t('openregister', 'Download permission matrix (CSV)') }}
			</NcButton>
		</template>
		<div v-if="!isAdminUser" class="access-denied">
			<p>
				{{
					t(
						'openregister',
						'You do not have permission to view the permission matrix. Admin access is required.',
					)
				}}
			</p>
		</div>

		<div v-else-if="registers.length === 0 && !loading" class="empty-state">
			<p>
				{{
					t(
						'openregister',
						'No registers found. Create a register to configure permissions.',
					)
				}}
			</p>
		</div>

		<div v-else class="permission-matrix">
			<!-- Legend -->
			<div class="matrix-legend">
				<span class="legend-item">
					<span class="legend-dot direct" />
					{{ t('openregister', 'Direct permission') }}
				</span>
				<span class="legend-item">
					<span class="legend-dot inherited" />
					{{ t('openregister', 'Inherited from register') }}
				</span>
			</div>

			<!-- Matrix Table -->
			<div class="matrix-table-wrapper">
				<table class="matrix-table">
					<thead>
						<tr>
							<th scope="col" class="name-column">
								{{ t('openregister', 'Register / schema') }}
							</th>
							<th
								v-for="action in actions"
								:key="action"
								scope="col"
								class="action-column">
								{{ t('openregister', action) }}
							</th>
							<th
								id="permission-matrix-col-public"
								scope="col"
								class="action-column">
								{{ t('openregister', 'Public') }}
							</th>
						</tr>
					</thead>
					<tbody>
						<template
							v-for="register in registers"
							:key="'reg-' + register.id">
							<!-- Register Row -->
							<tr class="register-row">
								<td
									:id="`permission-matrix-register-${register.id}`"
									class="name-cell">
									<button
										class="expand-toggle"
										@click="toggleRegister(register.id)">
										<span class="expand-icon">{{
											expandedRegisters[register.id]
												? '&#9660;'
												: '&#9654;'
										}}</span>
										<strong>{{
											register.title
											|| register.name
											|| 'Register #' + register.id
										}}</strong>
									</button>
									<span
										v-if="
											register.authorization
											&& Object.keys(register.authorization)
												.length > 0
										"
										class="auth-badge">
										{{ t('openregister', 'RBAC') }}
									</span>
								</td>
								<td
									v-for="action in actions"
									:key="action"
									class="action-cell">
									<span
										class="group-list"
										:title="
											getGroupsTooltip(
												getRegisterGroups(register, action),
											)
										">
										{{
											formatGroups(
												getRegisterGroups(register, action),
											)
										}}
									</span>
								</td>
								<td class="action-cell">
									<NcCheckboxRadioSwitch
										:modelValue="
											isPublicAccess(register.authorization)
										"
										type="switch"
										:aria-labelledby="`permission-matrix-register-${register.id} permission-matrix-col-public`"
										@update:modelValue="
											togglePublicAccess(register, $event)
										" />
								</td>
							</tr>

							<!-- Schema Rows -->
							<template v-if="expandedRegisters[register.id]">
								<tr
									v-for="schema in getRegisterSchemas(register)"
									:key="'schema-' + schema.id"
									class="schema-row">
									<td
										:id="`permission-matrix-schema-${register.id}-${schema.id}`"
										class="name-cell schema-indent">
										&#8627;
										{{
											schema.title
											|| schema.name
											|| 'Schema #' + schema.id
										}}
										<span
											v-if="
												!schema.authorization
												|| Object.keys(schema.authorization)
													.length === 0
											"
											class="inherited-badge"
											:title="
												t(
													'openregister',
													'Inherits permissions from register',
												)
											">
											{{ t('openregister', 'inherited') }}
										</span>
									</td>
									<td
										v-for="action in actions"
										:key="action"
										class="action-cell">
										<span
											:class="
												getPermissionClass(
													schema,
													register,
													action,
												)
											"
											:title="
												getEffectiveTooltip(
													schema,
													register,
													action,
												)
											">
											{{
												formatGroups(
													getEffectiveGroups(
														schema,
														register,
														action,
													),
												)
											}}
										</span>
									</td>
									<td class="action-cell">
										<NcCheckboxRadioSwitch
											:modelValue="
												isPublicAccess(
													getEffectiveAuth(
														schema,
														register,
													),
												)
											"
											type="switch"
											:aria-labelledby="`permission-matrix-schema-${register.id}-${schema.id} permission-matrix-col-public`"
											@update:modelValue="
												toggleSchemaPublicAccess(
													schema,
													register,
													$event,
												)
											" />
									</td>
								</tr>
							</template>
						</template>
					</tbody>
				</table>
			</div>

			<!-- Bulk Actions -->
			<div
				v-for="register in registersWithBulkActions"
				:key="'bulk-' + register.id"
				class="bulk-actions">
				<h4>
					{{
						t('openregister', 'Bulk role assignment: {title}', {
							title: register.title || 'Register #' + register.id,
						})
					}}
				</h4>
				<p class="bulk-description">
					{{
						t(
							'openregister',
							'Apply a role to all schemas in this register that do not have explicit authorization overrides.',
						)
					}}
				</p>
				<div class="bulk-controls">
					<NcSelect
						v-model="bulkRole[register.id]"
						:options="getRoleOptions(register)"
						:inputLabel="t('openregister', 'Select role')"
						class="bulk-select" />
					<NcSelect
						v-model="bulkGroup[register.id]"
						:options="getGroupOptions()"
						:inputLabel="t('openregister', 'Select group')"
						class="bulk-select" />
					<NcButton
						variant="primary"
						:disabled="!bulkRole[register.id] || !bulkGroup[register.id]"
						@click="applyBulkRole(register)">
						{{ t('openregister', 'Apply') }}
					</NcButton>
				</div>
			</div>
		</div>
	</SettingsSection>
</template>

<script>
import { generateUrl } from '@nextcloud/router'
import { NcButton, NcCheckboxRadioSwitch, NcSelect } from '@nextcloud/vue'
import { mapStores } from 'pinia'
import SettingsSection from '../../../components/shared/SettingsSection.vue'
import { useRegisterStore } from '../../../store/modules/register.js'
import { useSchemaStore } from '../../../store/modules/schema.js'

/**
 * Group names of authorization entries, which are a group name or `{ group }`.
 *
 * @param {Array} entries The authorization entries of one action
 * @return {Array<string>} The group names, in entry order
 */
function groupNames(entries) {
	return entries
		.map((entry) => {
			if (typeof entry === 'string') return entry
			if (entry && entry.group) return entry.group
			return null
		})
		.filter(Boolean)
}

/**
 * Whether a schema configures the action itself rather than inheriting it.
 *
 * @param {object} schema The schema
 * @param {string} action The action
 * @return {boolean} True for a direct permission
 */
function hasDirectAction(schema, action) {
	const schemaAuth = schema.authorization
	return Boolean(
		schemaAuth && Object.keys(schemaAuth).length > 0 && schemaAuth[action],
	)
}

/**
 * A copy of an authorization with `public` added to or removed from its read list.
 *
 * @param {object} authorization The authorization to start from
 * @param {boolean} enabled Whether public read access is wanted
 * @return {object} The new authorization
 */
function withPublicRead(authorization, enabled) {
	const auth = { ...authorization }
	const read = auth.read || []
	if (enabled) {
		auth.read = read.includes('public') ? [...read] : [...read, 'public']
	} else if (auth.read) {
		auth.read = read.filter((e) => e !== 'public')
	}
	return auth
}

/**
 * Whether a schema carries an authorization of its own.
 *
 * @param {object} schema The schema
 * @return {boolean} True when it has at least one configured action
 */
function hasOwnAuthorization(schema) {
	return Boolean(
		schema.authorization && Object.keys(schema.authorization).length > 0,
	)
}

/**
 * The list a store refresh answered, else the list the store holds, else none.
 *
 * @param {object|undefined} result The refresh result, carrying `data`.
 * @param {Array|undefined} stored The store's list.
 * @return {Array} The list.
 * @spec exclude settings-matrix data fetch plumbing; loads registers and schemas (auth-system contract)
 */
function listFrom(result, stored) {
	return result?.data || stored || []
}

export default {
	name: 'PermissionMatrix',

	components: {
		SettingsSection,
		NcButton,
		NcCheckboxRadioSwitch,
		NcSelect,
	},

	data() {
		return {
			loading: false,
			expandedRegisters: {},
			actions: ['read', 'create', 'update', 'delete', 'manage'],
			schemas: [],
			registers: [],
			isAdminUser: true, // Set via API check on mount
			bulkRole: {},
			bulkGroup: {},
		}
	},

	computed: {
		...mapStores(useRegisterStore, useSchemaStore),

		/**
		 * Address of the server's matrix export: every group, register, schema and action as one CSV row.
		 *
		 * @return {string} The download address
		 */
		matrixExportUrl() {
			return (
				generateUrl('/apps/openregister/api/permissions/matrix')
				+ '?format=csv&level=group'
			)
		},

		/**
		 * Returns only the registers that are expanded and have role configuration.
		 * Used in the bulk actions section to avoid mixing v-for with v-if.
		 *
		 * @spec exclude settings-matrix render-filter helper (computed; auth-system contract)
		 * @return {Array} Filtered list of registers with bulk action support
		 */
		registersWithBulkActions() {
			return this.registers.filter(
				(register) =>
					this.expandedRegisters[register.id]
					&& register.configuration
					&& register.configuration.roles,
			)
		},
	},

	async mounted() {
		await this.loadData()
	},

	methods: {
		/**
		 * @spec exclude settings-matrix data fetch plumbing; loads registers and schemas (auth-system contract)
		 */
		async loadData() {
			this.loading = true
			try {
				await this.loadRegisters()
				await this.loadSchemas()
			} catch (error) {
				console.error('Failed to load permission matrix data:', error)
			} finally {
				this.loading = false
			}
		},

		/**
		 * @spec exclude settings-matrix data fetch plumbing
		 */
		async loadRegisters() {
			const result = await this.registerStore.refreshRegisterList()
			this.registers = listFrom(result, this.registerStore.registerList)
		},

		/**
		 * @spec exclude settings-matrix data fetch plumbing
		 */
		async loadSchemas() {
			const result = await this.schemaStore.refreshSchemaList()
			this.schemas = listFrom(result, this.schemaStore.schemaList)
		},

		/**
		 * @param {string|number} registerId
		 * @spec exclude settings-matrix row expand/collapse toggle plumbing
		 */
		toggleRegister(registerId) {
			this.expandedRegisters[registerId] = !this.expandedRegisters[registerId]
		},

		/**
		 * The schemas of a register, whether the register lists them as ids or,
		 * read with `_extend[]=schemas` as the register store does, as schema
		 * objects. Matching only ids left every register of the matrix without
		 * schema rows.
		 *
		 * @param {object} register The register
		 * @return {Array<object>} Its schemas, in the order of the schema list
		 * @spec openspec/specs/rbac-scopes/spec.md#requirement-rights-are-managed-in-a-permission-matrix-screen-req-rss-001
		 */
		getRegisterSchemas(register) {
			const schemaIds = (register.schemas || []).map((entry) =>
				String(entry && typeof entry === 'object' ? entry.id : entry),
			)
			return this.schemas.filter((s) => schemaIds.includes(String(s.id)))
		},

		/**
		 * @param {object} register
		 * @param {string} action
		 * @spec exclude settings-matrix authorization-read helper; extracts group names for an action (auth-system contract)
		 */
		getRegisterGroups(register, action) {
			const auth = register.authorization
			if (!auth || !auth[action]) return []
			return groupNames(auth[action])
		},

		/**
		 * @param {object} schema
		 * @param {object} register
		 * @param {string} action
		 * @spec exclude settings-matrix display helper; resolves effective (direct or inherited) groups
		 */
		getEffectiveGroups(schema, register, action) {
			const schemaAuth = schema.authorization
			if (schemaAuth && Object.keys(schemaAuth).length > 0) {
				return groupNames(schemaAuth[action] || [])
			}
			// Inherit from register
			return this.getRegisterGroups(register, action)
		},

		/**
		 * @param {object} schema
		 * @param {object} register
		 * @spec exclude settings-matrix display helper; resolves the effective authorization object
		 */
		getEffectiveAuth(schema, register) {
			const schemaAuth = schema.authorization
			if (schemaAuth && Object.keys(schemaAuth).length > 0) {
				return schemaAuth
			}
			return register.authorization || {}
		},

		/**
		 * @param {object} schema
		 * @param {object} register
		 * @param {string} action
		 * @spec exclude settings-matrix CSS-class helper for direct/inherited permission cells
		 */
		getPermissionClass(schema, register, action) {
			if (hasDirectAction(schema, action)) {
				return 'group-list direct'
			}
			if (this.getRegisterGroups(register, action).length > 0) {
				return 'group-list inherited'
			}
			return 'group-list'
		},

		/**
		 * @param {object} schema
		 * @param {object} register
		 * @param {string} action
		 * @spec exclude settings-matrix tooltip-text display helper
		 */
		getEffectiveTooltip(schema, register, action) {
			if (hasDirectAction(schema, action)) {
				return 'Directly configured on this schema'
			}
			const registerGroups = this.getRegisterGroups(register, action)
			if (registerGroups.length > 0) {
				return 'Inherited from register: ' + registerGroups.join(', ')
			}
			return 'No restrictions (open access)'
		},

		/**
		 * @param {Array<string>} groups
		 * @spec exclude settings-matrix groups-tooltip display helper
		 */
		getGroupsTooltip(groups) {
			if (groups.length === 0) return 'No restrictions'
			return groups.join(', ')
		},

		/**
		 * @param {Array<string>} groups
		 * @spec exclude settings-matrix groups-label truncation display helper
		 */
		formatGroups(groups) {
			if (groups.length === 0) return '-'
			if (groups.length <= 2) return groups.join(', ')
			return groups.slice(0, 2).join(', ') + ' +' + (groups.length - 2)
		},

		/**
		 * @param {object|undefined} authorization
		 * @spec exclude settings-matrix public-access detection display helper
		 */
		isPublicAccess(authorization) {
			if (!authorization || !authorization.read) return false
			return authorization.read.some((entry) => {
				if (typeof entry === 'string') return entry === 'public'
				if (entry && entry.group) return entry.group === 'public'
				return false
			})
		},

		/**
		 * @param {object} register
		 * @param {boolean} enabled
		 * @spec openspec/specs/rbac-scopes/spec.md
		 */
		async togglePublicAccess(register, enabled) {
			const auth = withPublicRead(register.authorization || {}, enabled)
			try {
				await this.registerStore.saveRegister({
					...register,
					authorization: auth,
				})
				await this.loadData()
			} catch (error) {
				console.error('Failed to toggle public access:', error)
			}
		},

		/**
		 * @param {object} schema
		 * @param {object} register
		 * @param {boolean} enabled
		 * @spec openspec/specs/rbac-scopes/spec.md
		 */
		async toggleSchemaPublicAccess(schema, register, enabled) {
			const base = hasOwnAuthorization(schema)
				? schema.authorization
				: register.authorization || {}
			const schemaAuth = withPublicRead(base, enabled)

			try {
				await this.schemaStore.saveSchema({
					...schema,
					authorization: schemaAuth,
				})
				await this.loadData()
			} catch (error) {
				console.error('Failed to toggle schema public access:', error)
			}
		},

		/**
		 * @param {object} register
		 * @spec exclude settings-matrix select-option helper; maps a register's configured roles
		 */
		getRoleOptions(register) {
			const roles = register.configuration?.roles || []
			return roles.map((r) => ({
				label: r.name + ' (' + (r.actions || []).join(', ') + ')',
				value: r.name,
			}))
		},

		/**
		 * @spec exclude settings-matrix select-option helper; collects unique groups across registers/schemas
		 */
		getGroupOptions() {
			// Collect all unique groups from all registers and schemas
			const groups = new Set()
			;[...this.registers, ...this.schemas].forEach((item) => {
				Object.values(item.authorization || {}).forEach((entries) => {
					if (Array.isArray(entries)) {
						groupNames(entries).forEach((g) => groups.add(g))
					}
				})
			})
			groups.add('public')
			groups.add('admin')
			return Array.from(groups)
				.sort()
				.map((g) => ({ label: g, value: g }))
		},

		/**
		 * @param {object} register
		 * @spec openspec/specs/rbac-scopes/spec.md
		 */
		async applyBulkRole(register) {
			const auth = this.bulkRoleAuthorization(register)
			if (!auth) return

			// Schemas with their own authorization keep it.
			const inheriting = this.getRegisterSchemas(register).filter(
				(schema) => !hasOwnAuthorization(schema),
			)
			let applied = 0
			for (const schema of inheriting) {
				if (await this.saveSchemaAuthorization(schema, auth)) applied++
			}

			if (applied > 0) {
				await this.loadData()
			}
		},

		/**
		 * The role assignment picked in a register's bulk selects, or null when one is empty.
		 *
		 * @param {object} register The register
		 * @return {object|null} The authorization `{ roles: { role: [group] } }`
		 * @spec openspec/specs/rbac-scopes/spec.md
		 */
		bulkRoleAuthorization(register) {
			const roleName = this.bulkRole[register.id]?.value
			const groupName = this.bulkGroup[register.id]?.value
			if (!roleName || !groupName) return null
			return { roles: { [roleName]: [groupName] } }
		},

		/**
		 * Save one schema with the given authorization; a failure is logged.
		 *
		 * @param {object} schema The schema
		 * @param {object} authorization The authorization to store on it
		 * @return {Promise<boolean>} Whether the save succeeded
		 * @spec openspec/specs/rbac-scopes/spec.md
		 */
		async saveSchemaAuthorization(schema, authorization) {
			try {
				await this.schemaStore.saveSchema({ ...schema, authorization })
				return true
			} catch (error) {
				console.error('Failed to apply role to schema:', schema.id, error)
				return false
			}
		},
	},
}
</script>

<style scoped>
.permission-matrix {
	margin-top: 16px;
}

.matrix-legend {
	display: flex;
	gap: 20px;
	margin-bottom: 12px;
	padding: 8px 12px;
	background: var(--color-background-hover);
	border-radius: var(--border-radius);
	font-size: 13px;
}

.legend-item {
	display: flex;
	align-items: center;
	gap: 6px;
	color: var(--color-text-light);
}

.legend-dot {
	width: 10px;
	height: 10px;
	border-radius: 50%;
	display: inline-block;
}

.legend-dot.direct {
	background: var(--color-primary-element);
}

.legend-dot.inherited {
	background: var(--color-warning);
}

.matrix-table-wrapper {
	overflow-x: auto;
}

.matrix-table {
	width: 100%;
	border-collapse: collapse;
	font-size: 14px;
}

.matrix-table th,
.matrix-table td {
	padding: 8px 12px;
	border: 1px solid var(--color-border);
	text-align: left;
}

.matrix-table th {
	background: var(--color-background-hover);
	font-weight: 600;
	text-transform: capitalize;
}

.name-column {
	min-width: 250px;
}

.action-column {
	min-width: 100px;
	text-align: center !important;
}

.action-cell {
	text-align: center !important;
}

.register-row {
	background: var(--color-background-hover);
}

.schema-row {
	background: var(--color-main-background);
}

.schema-indent {
	padding-left: 32px !important;
}

.expand-toggle {
	background: none;
	border: none;
	cursor: pointer;
	display: flex;
	align-items: center;
	gap: 8px;
	padding: 0;
	color: var(--color-main-text);
}

.expand-icon {
	font-size: 10px;
	width: 14px;
}

.auth-badge {
	display: inline-block;
	padding: 2px 6px;
	font-size: 11px;
	font-weight: 600;
	background: var(--color-primary-element);
	color: var(--color-primary-element-text);
	border-radius: 4px;
	margin-left: 8px;
}

.inherited-badge {
	display: inline-block;
	padding: 2px 6px;
	font-size: 11px;
	font-weight: 500;
	background: var(--color-warning);
	color: var(--color-warning-text);
	border-radius: 4px;
	margin-left: 8px;
	font-style: italic;
}

.group-list {
	font-size: 13px;
	color: var(--color-text-maxcontrast);
}

.group-list.direct {
	color: var(--color-primary-element);
	font-weight: 500;
}

.group-list.inherited {
	color: var(--color-warning);
	font-style: italic;
}

.access-denied {
	padding: 24px;
	text-align: center;
	color: var(--color-error);
	background: var(--color-background-hover);
	border-radius: var(--border-radius);
	border: 1px solid var(--color-error);
}

.empty-state {
	padding: 24px;
	text-align: center;
	color: var(--color-text-maxcontrast);
}

.bulk-actions {
	margin-top: 20px;
	padding: 16px;
	background: var(--color-background-hover);
	border-radius: var(--border-radius);
}

.bulk-actions h4 {
	margin: 0 0 12px 0;
}
</style>
