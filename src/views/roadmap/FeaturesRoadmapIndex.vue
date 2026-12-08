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

			// The server carries the installed app's docs/features.json
			// (ShellBootReads, #2412); the manifest is never bundled (spec
			// features-roadmap-menu, "Manifest consumption in the app").
			features: loadState('openregister', 'features_roadmap_features', []),
			disabled: loadState('openregister', 'features_roadmap_disabled', false),
		}
	},
}
</script>
