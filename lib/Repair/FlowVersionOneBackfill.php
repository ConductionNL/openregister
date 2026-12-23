<?php

/**
 * Publishes version 1 of one existing flow and pins its in-flight runs to it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Repair
 * @package  OCA\OpenRegister\Repair
 *
 * @author    Conduction Development Team <dev@conduction.nl>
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
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Db\FlowRunMapperInterface;
use OCA\OpenRegister\Db\FlowVersion;
use OCA\OpenRegister\Db\FlowVersionMapperInterface;
use OCA\OpenRegister\Service\Flow\FlowDefinitionPinInterface;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * The per-flow step of {@see BackfillFlowVersions}: an enabled flow without any version row gets a
 * published version 1 over its pinned definition, and its unversioned active runs are pinned to it.
 * A disabled flow is never published: it switches nothing off by staying a draft.
 *
 * @spec openspec/specs/flow-definition-versioning/spec.md
 */
final class FlowVersionOneBackfill {

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Resolves the flow, version and run mappers and the definition pin lazily, as the repair step does.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * Version one flow and pin its in-flight runs.
	 *
	 * @param Flow $flow The flow.
	 *
	 * @return array{published: boolean, pinned: integer} What was done.
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md
	 */
	public function backfill(Flow $flow): array {
		$flowId = (string)$flow->getUuid();
		$versions = $this->container->get(FlowVersionMapperInterface::class);

		// Already versioned. Not "already run once" — the check is for any
		// version row at all, so a flow that was drafted but never published
		// is left as the draft its author made it. A disabled flow is left
		// alone too: publishing exists so live automations keep running, and
		// an import or a new flow lands disabled, as a draft, never published.
		if ($flow->getEnabled() !== true || $versions->highestVersion(flowUuid: $flowId) > 0) {
			return ['published' => false, 'pinned' => 0];
		}

		$versions->insert($this->publishedVersionOne(flow: $flow, hash: $this->pinnedDefinition(flow: $flow)));

		$flow->setVersion(1);
		$flow->setLifecycleStatus(FlowVersion::STATUS_PUBLISHED);
		$this->container->get(FlowMapperInterface::class)->update($flow);

		$pinned = $this->container->get(FlowRunMapperInterface::class)
			->pinUnversionedActive(flowUuid: $flowId, version: 1);

		return ['published' => true, 'pinned' => $pinned];

	}//end backfill()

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
