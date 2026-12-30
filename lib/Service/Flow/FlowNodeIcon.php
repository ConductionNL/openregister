<?php

/**
 * Resolves the icon a palette entry shows for a node.
 *
 * Split out of FlowNodeRegistry, whose class complexity sat over the
 * configured threshold. The registry still owns the catalogue; this class only
 * resolves an icon, falling back to the app's own when the node's is missing.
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
 * A node's palette icon, with the app's icon as the fallback.
 *
 * @spec openspec/specs/flow-nodes/spec.md
 */
class FlowNodeIcon {

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface    $logger Records a node that names a missing icon.
	 * @param IURLGenerator|null $urls   Resolves the app's fallback icon; absent, the fallback is no icon.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly ?IURLGenerator $urls = null,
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
