<script setup>
import { translate as t } from '@nextcloud/l10n'
import { endpointStore, navigationStore } from '../../store/store.js'
</script>

<template>
	<div class="detailContainer">
		<div id="app-content">
			<div>
				<div class="head">
					<h1 class="h1">
						{{ endpointStore.endpointItem.name }}
					</h1>

					<NcActions
						:primary="true"
						:menuName="t('openregister', 'Actions')">
						<template #icon>
							<DotsHorizontal :size="20" />
						</template>
						<NcActionButton
							closeAfterClick
							@click="navigationStore.setModal('editEndpoint')">
							<template #icon>
								<Pencil :size="20" />
							</template>
							{{ t('openregister', 'Edit') }}
						</NcActionButton>
						<NcActionButton closeAfterClick @click="testEndpoint()">
							<template #icon>
								<PlayCircle :size="20" />
							</template>
							{{ t('openregister', 'Test') }}
						</NcActionButton>
						<NcActionButton
							closeAfterClick
							@click="navigationStore.setDialog('deleteEndpoint')">
							<template #icon>
								<TrashCanOutline :size="20" />
							</template>
							{{ t('openregister', 'Delete') }}
						</NcActionButton>
					</NcActions>
				</div>
				<span>{{ endpointStore.endpointItem.description }}</span>

				<div class="detailGrid">
					<div class="gridContent gridFullWidth">
						<b>{{ t('openregister', 'ID:') }}</b>
						<p>{{ endpointStore.endpointItem.uuid }}</p>
					</div>
					<div class="gridContent gridFullWidth">
						<b>{{ t('openregister', 'Endpoint path') }}:</b>
						<p>{{ endpointStore.endpointItem.endpoint }}</p>
					</div>
					<div class="gridContent">
						<b>{{ t('openregister', 'Method') }}:</b>
						<p>{{ endpointStore.endpointItem.method }}</p>
					</div>
					<div class="gridContent">
						<b>{{ t('openregister', 'Target type') }}:</b>
						<p>{{ endpointStore.endpointItem.targetType }}</p>
					</div>
					<div class="gridContent">
						<b>{{ t('openregister', 'Target ID') }}:</b>
						<p>
							{{
								endpointStore.endpointItem.targetId
								|| t('openregister', 'N/A')
							}}
						</p>
					</div>
					<div class="gridContent">
						<b>{{ t('openregister', 'Version') }}:</b>
						<p>{{ endpointStore.endpointItem.version }}</p>
					</div>
					<div
						v-if="
							endpointStore.endpointItem.groups
							&& endpointStore.endpointItem.groups.length > 0
						"
						class="gridContent gridFullWidth">
						<b>{{ t('openregister', 'Allowed groups') }}:</b>
						<p>{{ endpointStore.endpointItem.groups.join(', ') }}</p>
					</div>
				</div>
				<!-- Add more endpoint-specific details here -->
			</div>
		</div>
	</div>
</template>

<script>
import { NcActionButton, NcActions } from '@nextcloud/vue'
import DotsHorizontal from 'vue-material-design-icons/DotsHorizontal.vue'
import Pencil from 'vue-material-design-icons/Pencil.vue'
import PlayCircle from 'vue-material-design-icons/PlayCircle.vue'
import TrashCanOutline from 'vue-material-design-icons/TrashCanOutline.vue'

export default {
	name: 'EndpointDetails',
	components: {
		NcActions,
		NcActionButton,
		DotsHorizontal,
		Pencil,
		PlayCircle,
		TrashCanOutline,
	},

	methods: {
		/**
		 * @spec exclude detail-view action button wiring; delegates to endpointStore.testEndpoint and surfaces a toast (endpoint test contract owned by oas-validation)
		 */
		testEndpoint() {
			endpointStore
				.testEndpoint(endpointStore.endpointItem)
				.then((result) => {
					if (result.success) {
						OCP.Toast.success('Endpoint tested successfully')
					} else {
						OCP.Toast.error(
							`Endpoint test failed: ${result.error || result.message}`,
						)
					}
				})
				.catch((error) => {
					OCP.Toast.error(`Error testing endpoint: ${error.message}`)
				})
		},
	},
}
</script>

<style>
/* Styles remain the same */
</style>
