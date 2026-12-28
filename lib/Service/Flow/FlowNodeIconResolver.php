<?php

/**
 * A flow node's icon, with the app's own as the fallback.
 *
 * Populated by dispatching {@see RegisterFlowNodesEvent}, the same way core's
 * workflow engine populates its operator list. The palette a flow author sees
 * is this catalogue; the step a run executes is resolved out of it by `type`.
 *
 * This is what makes "apps present nodes through OpenRegister" true rather than
 * aspirational: hermiq contributes an agent step, openconnector contributes a
 * synchronisation step, and neither one needs an engine change or a release of
 * OpenRegister to do it.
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
 * Resolves a node's icon on its own, so a missing one never drops the node from the palette.
 *
 * @spec openspec/specs/flow-nodes/spec.md
 */
final class FlowNodeIconResolver {

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface    $logger The logger.
	 * @param IURLGenerator|null $urls   Resolves the fallback icon; absent, a node without an icon of its own is served with none.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly ?IURLGenerator $urls=null,
	) {
	}//end __construct()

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
	public function iconFor(IFlowNode $node, string $type): ?string {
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
