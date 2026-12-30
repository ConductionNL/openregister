<script setup>
import { translate as t } from '@nextcloud/l10n'
import { objectStore } from '../../store/store.js'
</script>

<template>
	<NcAppContent>
		<template #list>
			<ObjectsList />
		</template>
		<template #default>
			<NcEmptyContent
				v-if="!objectStore.objectItem || !isObjectsRoute"
				class="detailContainer"
				:name="t('openregister', 'No object selected')">
				<template #icon>
					<DatabaseOutline />
				</template>
				<template #action>
					<NcButton variant="primary" @click="addObject">
						{{ t('openregister', 'Add object') }}
					</NcButton>
				</template>
			</NcEmptyContent>
			<ObjectDetails v-if="objectStore.objectItem && isObjectsRoute" />
		</template>
	</NcAppContent>
</template>

<script>
import { NcAppContent, NcButton, NcEmptyContent } from '@nextcloud/vue'
import DatabaseOutline from 'vue-material-design-icons/DatabaseOutline.vue'
import ObjectDetails from './ObjectDetails.vue'
import ObjectsList from './ObjectsList.vue'
import { openAddObjectModal } from '../../composables/openAddObject.js'

export default {
	name: 'ObjectsIndex',
	components: {
		NcAppContent,
		NcEmptyContent,
		NcButton,
		ObjectsList,
		ObjectDetails,
		DatabaseOutline,
	},

	computed: {
		// Only /objects renders the ObjectDetails surface. Other routes
		// (e.g. /registers/:id) share this view tree via NcAppContent but
		// fall back to the empty state; a deep link to one object is the
		// declarative objectDetail page.
		isObjectsRoute() {
			return this.$route.path === '/objects'
		},
	},

	methods: {
		/**
		 * Open the add-object modal with register/schema context.
		 *
		 * @spec exclude UI plumbing — store-set + modal dispatch; object creation contract owned by object-lifecycle.
		 * @return {void}
		 */
		addObject() {
			openAddObjectModal()
		},
	},
}
</script>
