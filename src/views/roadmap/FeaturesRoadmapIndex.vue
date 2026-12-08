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
 * below keep the route usable. `features` falls back to the list built into
 * the bundle from docs/features.json, so the Features tab is never empty
 * while the app has features (openregister#2412).
 *
 * @spec openspec/specs/features-roadmap-menu/spec.md
 */
import { NcAppContent } from '@nextcloud/vue'
// The feature list is generated into docs/features.json at build time
// (openspec/specs). The release leaves docs/ out, so the server cannot read
// it at runtime; the bundle carries it instead (openregister#2412).
import bundledFeatures from '../../../docs/features.json'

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

			features: loadState('openregister', 'features_roadmap_features', bundledFeatures),
			disabled: loadState('openregister', 'features_roadmap_disabled', false),
		}
	},
}
</script>
