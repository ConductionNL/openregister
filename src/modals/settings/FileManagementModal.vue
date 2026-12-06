<template>
	<CnDialog
		v-if="show"
		:name="t('openregister', 'File Vectorization')"
		size="large"
		@closing="$emit('closing')">
		<div class="file-config-content">
			<!-- Using Pre-Generated Chunks -->
			<div class="info-box">
				<InformationOutline :size="20" />
				<div>
					<h4>{{ t('openregister', 'Using Pre-Generated Chunks') }}</h4>
					<p>
						{{
							t(
								'openregister',
								'Text chunks are generated during file extraction and stored in the database. Vectorization reads these pre-chunked files and converts them to embeddings.',
							)
						}}
					</p>
					<p>
						<strong>{{
							t(
								'openregister',
								'To adjust chunk size or strategy, go to file configuration → processing limits.',
							)
						}}</strong>
					</p>
				</div>
			</div>

			<!-- Vectorization Settings -->
			<div class="config-section">
				<h3>{{ t('openregister', '🔢 Vectorization Settings') }}</h3>

				<VectorizationSwitchField
					v-model="config.vectorizationEnabled"
					:label="t('openregister', 'Enable automatic file vectorization')"
					:hint="
						t(
							'openregister',
							'Automatically generate vector embeddings from text chunks when files are uploaded and processed',
						)
					" />
			</div>

			<VectorizationBatchSection
				v-if="config.vectorizationEnabled"
				v-model:batchSize="config.batchSize"
				v-model:autoRetry="config.autoRetry"
				:hint="chunkBatchSizeHint" />
		</div>

		<template #actions>
			<SettingsSaveActions
				:saving="saving"
				@cancel="$emit('closing')"
				@save="saveConfiguration" />
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import InformationOutline from 'vue-material-design-icons/InformationOutline.vue'
import SettingsSaveActions from './SettingsSaveActions.vue'
import VectorizationBatchSection from './vectorization/VectorizationBatchSection.vue'
import VectorizationSwitchField from './vectorization/VectorizationSwitchField.vue'
import {
	chunkBatchSizeHint,
	saveSettings,
} from './vectorization/vectorizationSettings.js'

export default {
	name: 'FileManagementModal',

	components: {
		CnDialog,
		InformationOutline,
		VectorizationBatchSection,
		SettingsSaveActions,
		VectorizationSwitchField,
	},

	props: {
		show: { type: Boolean, required: true },
	},

	data() {
		return {
			saving: false,

			config: {
				vectorizationEnabled: true,
				batchSize: 25,
				autoRetry: true,
			},
		}
	},

	computed: {
		chunkBatchSizeHint,
	},

	watch: {
		show: {
			immediate: true,
			/**
			 * Read the stored settings each time the dialog opens.
			 *
			 * @param {boolean} open Whether the dialog is open
			 */
			handler(open) {
				if (open) {
					this.loadConfiguration()
				}
			},
		},
	},

	methods: {
		/**
		 * The stored file vectorization switch and batch size, from the file settings.
		 *
		 * @spec exclude Modal load plumbing — reads the file settings the save below writes.
		 */
		async loadConfiguration() {
			try {
				const { data } = await axios.get(
					generateUrl('/apps/openregister/api/v1/settings/files'),
				)
				if (typeof data?.vectorizationEnabled === 'boolean') {
					this.config = {
						...this.config,
						vectorizationEnabled: data.vectorizationEnabled,
						batchSize: data.batchSize ?? this.config.batchSize,
					}
				}
			} catch (error) {
				console.error('Failed to load file settings:', error)
			}
		},

		/**
		 * @spec exclude Modal save plumbing — patches the two file settings this dialog edits.
		 */
		saveConfiguration() {
			return saveSettings(this, {
				send: () =>
					axios.patch(
						generateUrl('/apps/openregister/api/v1/settings/files'),
						{
							vectorizationEnabled: this.config.vectorizationEnabled,
							batchSize: this.config.batchSize,
						},
					),
				done: this.t(
					'openregister',
					'File vectorization configuration saved successfully',
				),
			})
		},
	},
}
</script>

<style scoped lang="scss">
@use '../../styles/modals.scss' as *;

@include config-content('file-config');

@include info-box;

@include config-section;

@include form-group;

/* Actions layout */
@include deep-dialog-actions;

@include media-max-width-768px;
</style>
