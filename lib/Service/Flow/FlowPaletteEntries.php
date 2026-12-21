<?php

/**
 * One palette entry per flow node: metadata, role, taxonomy, icon and config surface.
 *
 * Split out of FlowNodeRegistry, which keeps the catalogue itself (registration,
 * lookup, renames); this class only turns one registered node into the plain
 * data an editor renders.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-nodes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCP\IURLGenerator;
use Psr\Log\LoggerInterface;

/**
 * Builds the palette entry of one flow node.
 */
class FlowPaletteEntries {

	/**
	 * Reads role, kind and category of a node; built from the same logger, as
	 * FlowNodeRegistry builds its own.
	 *
	 * @var FlowNodeTaxonomyResolver
	 */
	private readonly FlowNodeTaxonomyResolver $taxonomy;

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface    $logger Says when a node's icon does not resolve.
	 * @param IURLGenerator|null $urls   Resolves the app icon used as fallback.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly ?IURLGenerator $urls = null,
	) {
		$this->taxonomy = new FlowNodeTaxonomyResolver($this->logger);
	}//end __construct()

	/**
	 * One palette entry: the node's metadata, role, taxonomy and config surface.
	 *
	 * The `aliases` slot is left empty here: the rename map lives in
	 * FlowNodeRegistry, which fills it in place so the key order stays.
	 *
	 * @param IFlowNode  $node The node.
	 * @param int|string $id   Its type id, as the catalogue keys it.
	 *
	 * @return array<string, mixed> The entry.
	 *
	 * @throws \Throwable Whatever the node's metadata throws; FlowNodeRegistry::palette() drops and logs that node.
	 *
	 * @spec openspec/specs/flow-nodes/spec.md
	 */
	public function entry(IFlowNode $node, int|string $id): array {
		$entry = [
			'id' => $id,
			'displayName' => $node->getDisplayName(),
			'description' => $node->getDescription(),
			'icon' => $this->iconFor(node: $node, type: $id),
			// ALWAYS present, and always one of trigger/step/end. An
			// editor that had to infer this fell back to matching the
			// id against a naming convention, which mis-labels every
			// node another app contributes under a name that does not
			// fit the pattern. The engine knows; it says so.
			'role' => $this->taxonomy->roleOf(node: $node),
			// ALWAYS present, both of them, defaulted here rather than
			// on the interface. 43 of 64 step types on a measured
			// instance come from other repositories on their own
			// release cycles, so a required declaration would mean
			// either breaking those apps or guessing their semantics —
			// and a guessed `serviceTask` in a BPMN export is a wrong
			// answer wearing the appearance of a right one. An honest
			// `other` in the palette is visible and gets fixed.
			'kind' => $this->taxonomy->kindOf(node: $node),
			'category' => $this->taxonomy->categoryOf(node: $node),
			// Ids that used to mean this node. An editor resolving a
			// STORED flow looks its types up in this catalogue, so
			// without the aliases a flow saved before a rename shows a
			// raw type id where its name should be — the engine
			// resolves it perfectly well through FlowNodeRegistry's rename map and only the
			// display breaks, which is the sort of half-failure nobody
			// files. Published rather than duplicated in each editor,
			// so the map has one home.
			'aliases' => [],
			// The right an author needs to place this step, as the node
			// declares it for a step with no configuration; null when it
			// needs none. The administrator's map and the caller's `locked`
			// are applied by FlowNodeRightsGuard, which also checks every
			// save, so this is advice and never the control.
			'requiresRight' => $this->requiredRightOf(node: $node),
		];

		return $this->withConfigSurface(node: $node, entry: $entry);
	}//end entry()

	/**
	 * A palette entry with the node's config vocabulary and form, when it declares them.
	 *
	 * @param IFlowNode            $node  The node.
	 * @param array<string, mixed> $entry The entry so far.
	 *
	 * @return array<string, mixed> The entry.
	 */
	private function withConfigSurface(IFlowNode $node, array $entry): array {
		// The node's config vocabulary, when it declares one. This is
		// what stops a second, hand-maintained table of accepted keys
		// from existing somewhere else and drifting: hydra's
		// `scripts/test-flow-definitions.sh` keeps exactly such a table
		// today, and a table maintained in another repository is only
		// ever correct until the next node ships a key.
		//
		// ABSENT rather than empty when the node declares nothing, so a
		// consumer can tell "reads no config" (`[]`, which
		// openregister.switch really means) from "did not say", which
		// is every node predating IFlowNodeConfigKeys and must not be
		// read as a licence to reject its keys.
		if (($node instanceof IFlowNodeConfigKeys) === true) {
			$entry['configKeys'] = array_values($node->configKeys());
		}

		// The node's own form, when it describes one. Absent — not
		// empty — when it does not, for the same reason `configKeys`
		// is: the editor must be able to tell "this node described no
		// form, fall back to raw JSON" from "this node has no fields",
		// and an empty array would say the second while meaning the
		// first.
		if (($node instanceof IFlowNodeConfigForm) === true) {
			$entry['configForm'] = array_values($node->configForm());
		}

		return $entry;
	}//end withConfigSurface()

	/**
	 * The right a node declares for a step with no configuration, or null.
	 *
	 * @param IFlowNode $node The node.
	 *
	 * @return string|null The right.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-step-type-can-require-a-named-right
	 */
	private function requiredRightOf(IFlowNode $node): ?string {
		if (($node instanceof IFlowNodeRequiresRight) === false) {
			return null;
		}

		return $node->requiredRight(config: []);
	}//end requiredRightOf()

	/**
	 * A node's icon, or the app's own when the node's does not resolve.
	 *
	 * 🔴 A MISSING ICON USED TO DELETE THE NODE. `IURLGenerator::imagePath()`
	 * throws for an image the server does not ship, `palette()` caught that
	 * along with everything else, and the node simply was not in the
	 * catalogue: `openregister.lock-object` and `openregister.unlock-object`
	 * shipped pointing at `actions/lock.svg` and `actions/unlock.svg`, which
	 * NEITHER NC 33 NOR NC 34 has, so neither node could be added to a flow
	 * from the editor at all. Nothing failed; they were absent. Core's icon
	 * set is not a stable API and the next node to name a retired icon would
	 * have vanished the same way.
	 *
	 * So an icon is now resolved on its own, an unresolvable one is an ERROR
	 * naming the type and the icon, and the node is served with the app's icon
	 * instead of being dropped. A node the author can see and place with the
	 * wrong picture is strictly better than a node that does not exist.
	 *
	 * @param IFlowNode $node The node.
	 * @param string $type Its type id, for the message.
	 *
	 * @return string|null The icon path, the app's icon, or null when neither resolves.
	 *
	 * @spec openspec/specs/flow-nodes/spec.md
	 */
	private function iconFor(IFlowNode $node, string $type): ?string {
		try {
			return $node->getIcon();
		} catch (\Throwable $missing) {
			$this->logMissingIcon(type: $type, missing: $missing);
		}

		return $this->appIcon();
	}//end iconFor()

	/**
	 * Say that a node names an icon this server does not have.
	 *
	 * @param string     $type    The node's type id.
	 * @param \Throwable $missing What resolving the icon threw.
	 *
	 * @return void
	 */
	private function logMissingIcon(string $type, \Throwable $missing): void {
		$this->logger->error(
			message: sprintf(
				'[FlowNodeRegistry] The node "%s" names an icon this server does not have (%s); '
				. 'it is served with the app icon instead. Point it at an image that exists.',
				$type,
				$missing->getMessage()
			),
			context: ['file' => __FILE__, 'line' => __LINE__, 'type' => $type, 'exception' => $missing]
		);
	}//end logMissingIcon()

	/**
	 * The app's own icon, or null when that does not resolve either.
	 *
	 * @return string|null The icon path.
	 */
	private function appIcon(): ?string {
		try {
			return $this->urls?->imagePath('openregister', 'app-dark.svg');
		} catch (\Throwable $noFallback) {
			return null;
		}
	}//end appIcon()

}//end class
