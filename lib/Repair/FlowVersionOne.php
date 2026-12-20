<?php

/**
 * Version 1 of a pre-versioning flow: its pinned definition and its published row.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Repair
 * @package  OCA\OpenRegister\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-definition-versioning/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Repair;

use DateTime;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowVersion;
use OCA\OpenRegister\Service\Flow\FlowDefinitionPinInterface;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * Builds the published version 1 that BackfillFlowVersions stores for a flow.
 *
 * @spec openspec/specs/flow-definition-versioning/spec.md
 */
final class FlowVersionOne {

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The app container, read lazily like the repair step itself.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {

	}//end __construct()

	/**
	 * Pin the flow's definition and return its unsaved, published version 1.
	 *
	 * @param Flow $flow The flow.
	 *
	 * @return FlowVersion The unsaved version row.
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md
	 */
	public function forFlow(Flow $flow): FlowVersion {
		return $this->publishedVersionOne(flow: $flow, hash: $this->pinnedDefinition(flow: $flow));
	}//end forFlow()

	/**
	 * Store the flow's graph as a pinned definition.
	 *
	 * @param Flow $flow The flow.
	 *
	 * @return string The definition hash.
	 *
	 * @throws RuntimeException When the definition could not be stored.
	 */
	private function pinnedDefinition(Flow $flow): string {
		$graph = [
			'nodes' => ($flow->getNodes() ?? []),
			'edges' => ($flow->getEdges() ?? []),
			'limits' => ($flow->getLimits() ?? []),
			'executionMode' => (string)($flow->getExecutionMode() ?? Flow::MODE_ASYNC),
		];

		$hash = $this->container->get(FlowDefinitionPinInterface::class)->pin(flow: $graph, flowId: (string)$flow->getUuid());
		if ($hash === null) {
			throw new RuntimeException('the definition could not be stored');
		}

		return $hash;
	}//end pinnedDefinition()

	/**
	 * Version 1 of the flow, published, with the flow's ownership.
	 *
	 * @param Flow   $flow The flow.
	 * @param string $hash The pinned definition's hash.
	 *
	 * @return FlowVersion The unsaved version row.
	 */
	private function publishedVersionOne(Flow $flow, string $hash): FlowVersion {
		$version = new FlowVersion();
		$version->setFlowUuid((string)$flow->getUuid());
		$version->setVersion(1);
		// PUBLISHED, not draft. Every one of these flows was live before the
		// upgrade; delivering them as drafts would silently switch off every
		// automation on the instance, which is the outage this step exists to
		// prevent.
		$version->setStatus(FlowVersion::STATUS_PUBLISHED);
		$version->setDefinitionHash($hash);
		$version->setOwner($flow->getOwner());
		$version->setOrganisation($flow->getOrganisation());
		$version->setPublishedAt(new DateTime());
		$version->setCreated(new DateTime());

		return $version;
	}//end publishedVersionOne()
}//end class
