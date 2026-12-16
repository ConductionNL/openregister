<script setup>
import axios from '@nextcloud/axios'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { navigationStore, registerStore, schemaStore } from '../../store/store.js'
</script>

<template>
	<CnDialog
		v-if="navigationStore.modal === 'exportRegister'"
		:name="t('openregister', 'Export objects')"
		size="small"
		noClose>
		<NcNoteCard v-if="error" type="error">
			<p>{{ error }}</p>
		</NcNoteCard>

		<div class="formContainer">
			<p>
				{{
					t(
						'openregister',
						'Export "{schema}" objects from "{register}"',
						{ schema: schemaTitle, register: registerTitle },
					)
				}}
			</p>

			<div class="formGroup">
				<label>{{ t('openregister', 'Export format:') }}</label>
				<NcSelect
					v-model="exportFormat"
					:inputLabel="t('openregister', 'Export format:')"
					:options="exportFormats"
					optionLabel="label"
					optionValue="value"
					:reduce="(option) => option.value" />
			</div>
		</div>

		<template #actions>
			<CloseCancelButton
				:label="t('openregister', 'Cancel')"
				@click="closeModal" />
			<BusyButton
				:busy="loading"
				:disabled="loading"
				variant="primary"
				@click="exportObjects">
				<template #icon>
					<Export :size="20" />
				</template>
				{{ t('openregister', 'Export') }}
			</BusyButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { NcNoteCard, NcSelect } from '@nextcloud/vue'
import Export from 'vue-material-design-icons/Export.vue'
import BusyButton from '../../components/shared/BusyButton.vue'
import CloseCancelButton from '../../components/shared/CloseCancelButton.vue'

/**
 * Whether both the register and the schema have an id.
 *
 * @param {object|null} register The selected register
 * @param {object|null} schema The selected schema
 * @return {boolean} True when both have one
 */
function hasIds(register, schema) {
	return Boolean(register?.id && schema?.id)
}

/**
 * The register and schema as they appear in the export URL: slug, else id.
 *
 * @param {object} register The selected register
 * @param {object} schema The selected schema
 * @return {Array<string>} The register and schema slugs
 */
function exportSlugs(register, schema) {
	return [register.slug || register.id, schema.slug || schema.id]
}

/**
 * The formats the dialog offers, with the extension a download without a
 * server file name gets (export-open-formats-and-public-download, task 3.1).
 * Format names are product and file-type names, the same in every language.
 *
 * @spec openspec/changes/archive/2026-11-30-export-open-formats-and-public-download/tasks.md#3.1
 */
const EXPORT_FORMATS = [
	{ label: 'Excel', value: 'excel', extension: 'xlsx' },
	{ label: 'CSV', value: 'csv', extension: 'csv' },
	{ label: 'TSV', value: 'tsv', extension: 'tsv' },
	{ label: 'JSON', value: 'json', extension: 'json' },
	{ label: 'XML', value: 'xml', extension: 'xml' },
	{ label: 'PDF', value: 'pdf', extension: 'pdf' },
]

/**
 * The file extension of a format; Excel's when the format is unknown, as the
 * server answers an unknown format with Excel.
 *
 * @param {string} format The export format
 * @return {string} The extension
 * @spec openspec/changes/archive/2026-11-30-export-open-formats-and-public-download/tasks.md#3.1
 */
export function exportExtension(format) {
	return (
		EXPORT_FORMATS.find((entry) => entry.value === format) || EXPORT_FORMATS[0]
	).extension
}

/**
 * Download the objects of a register and schema in the given format.
 *
 * @param {Array<string>} slugs The register and schema slugs
 * @param {string} format The export format
 * @return {Promise<object>} The blob response
 */
function requestExport(slugs, format) {
	const url = generateUrl(
		`/apps/openregister/api/v1/objects/${slugs[0]}/${slugs[1]}/export`,
	)
	const params = {
		type: format,
	}

	return axios({
		url,
		method: 'GET',
		params,
		responseType: 'blob',
	})
}

/**
 * Why the export failed: the server's message or error, the error's message,
 * or a generic one. The export is requested as a blob, so a refusal's JSON
 * body arrives as a Blob and is read first; without that the dialog said
 * "Request failed with status code 501" instead of naming the missing
 * office server (export-pdf-format).
 *
 * @param {Error} error What went wrong
 * @return {Promise<string>} The message
 */
async function exportFailureMessage(error) {
	const data = await failureBody(error.response?.data)
	return (
		data?.message
		|| data?.error
		|| error.message
		|| t('openregister', 'Failed to export objects')
	)
}

/**
 * A failed response's body as an object: a Blob body is read as JSON (null
 * when it is not JSON), any other body is returned as it is.
 *
 * @param {object|Blob|undefined} data The response body
 * @return {Promise<object|null|undefined>} The body
 */
async function failureBody(data) {
	if (!data || typeof data.text !== 'function') {
		return data
	}
	try {
		return JSON.parse(await data.text())
	} catch {
		return null
	}
}

export default {
	name: 'ExportRegister',
	components: {
		CnDialog,
		NcNoteCard,
		NcSelect,
		// Icons
		Export,
		BusyButton,
		CloseCancelButton,
	},

	data() {
		return {
			loading: false,
			error: null,
			exportFormat: 'excel',
			exportFormats: EXPORT_FORMATS.map(({ label, value }) => ({
				label,
				value,
			})),
		}
	},

	computed: {
		/**
		 * @spec exclude Computed register title for display; UI presentation helper.
		 */
		registerTitle() {
			const item = registerStore.registerItem
			return item?.title || t('openregister', 'Unknown')
		},

		/**
		 * @spec exclude Computed schema title for display; UI presentation helper.
		 */
		schemaTitle() {
			const item = schemaStore.schemaItem
			return item?.title || t('openregister', 'Unknown')
		},
	},

	methods: {
		/**
		 * @spec exclude Modal close handler resetting navigationStore.modal and form state; UI plumbing.
		 */
		closeModal() {
			navigationStore.setModal(false)
			this.loading = false
			this.error = null
			this.exportFormat = 'excel'
		},

		/**
		 * @spec exclude Export handler triggering the objects export endpoint download; UI orchestration plumbing.
		 */
		async exportObjects() {
			if (!hasIds(registerStore.registerItem, schemaStore.schemaItem)) {
				this.error = t('openregister', 'Register and schema are required')
				return
			}

			this.loading = true
			this.error = null

			try {
				await this.downloadExport()
			} catch (error) {
				this.error = await exportFailureMessage(error)
			} finally {
				this.loading = false
			}
		},

		/**
		 * Download the export of the current register and schema, save it
		 * and close.
		 *
		 * @return {Promise<void>}
		 */
		async downloadExport() {
			const slugs = exportSlugs(
				registerStore.registerItem,
				schemaStore.schemaItem,
			)
			const response = await requestExport(slugs, this.exportFormat)
			this.saveExport(response, slugs)
			this.closeModal()
		},

		/**
		 * Hand the exported file to the browser as a download.
		 *
		 * @param {object} response The export response
		 * @param {Array<string>} slugs The register and schema slugs
		 * @spec exclude UI plumbing — turns the export response into a browser download
		 * @return {void}
		 */
		saveExport(response, slugs) {
			const blob = new Blob([response.data], {
				type: response.headers['content-type'],
			})
			const downloadUrl = window.URL.createObjectURL(blob)
			const link = document.createElement('a')

			link.href = downloadUrl
			link.download = this.exportFileName(response, slugs)
			document.body.appendChild(link)
			link.click()
			document.body.removeChild(link)
			window.URL.revokeObjectURL(downloadUrl)
		},

		/**
		 * The file name the server gives, else one from the slugs, the date and the format.
		 *
		 * @param {object} response The export response
		 * @param {Array<string>} slugs The register and schema slugs
		 * @spec exclude UI plumbing — names the downloaded export file
		 * @return {string} The file name
		 */
		exportFileName(response, slugs) {
			const contentDisposition = response.headers['content-disposition']
			if (contentDisposition) {
				return contentDisposition.split('filename=')[1].replace(/"/g, '')
			}
			const extension = exportExtension(this.exportFormat)
			return `${slugs[0]}_${slugs[1]}_${new Date().toISOString().split('T')[0]}.${extension}`
		},
	},
}
</script>

<style lang="scss">
@use '../../styles/modals.scss' as *;

@include form-container;

.formGroup {
	display: flex;
	flex-direction: column;
	gap: 0.5rem;
}

.formGroup label {
	font-weight: bold;
}
</style>
