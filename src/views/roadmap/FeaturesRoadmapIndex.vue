<template>
	<NcAppContent>
		<CnFeaturesAndRoadmapView
			:repo="repo"
			:features="features"
			:disabled="disabled" />
	</NcAppContent>
</template>

<script>
import { CnFeaturesAndRoadmapView } from '@conduction/nextcloud-vue'
import { loadState } from '@nextcloud/initial-state'
/**
 * Features & Roadmap route view (pilot — add-features-roadmap-menu).
 *
 * Thin wrapper around `CnFeaturesAndRoadmapView` from `@conduction/nextcloud-vue`.
 * `repo`, `features` and `disabled` come from server-provided initial state when
 * available (task 5.11 wires `openregister::features_roadmap_enabled` /
 * `openregister::github_repo` through `IInitialState`); until then the fallbacks
 * below keep the route usable.
 */
import { NcAppContent } from '@nextcloud/vue'
// The features manifest ships in the repo (docs/features.json) and is bundled
// at build time: nothing on the server provides it as initial state, so the
// tab rendered its empty state on every instance (#2412).
import shippedFeatures from '../../../docs/features.json'

export default {
	name: 'FeaturesRoadmapIndex',

	components: {
		NcAppContent,
		CnFeaturesAndRoadmapView,
	},

	data() {
		return {
			repo: loadState(
				'openregister',
				'features_roadmap_repo',
				'ConductionNL/openregister',
			),

			features: loadState('openregister', 'features_roadmap_features', shippedFeatures),
			disabled: loadState('openregister', 'features_roadmap_disabled', false),
		}
	},
}
</script>
