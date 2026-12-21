<?php

/**
 * The flow head's version rows and the reading of pinned graphs.
 *
 * Split out of FlowVersionService so the lifecycle transitions (publish,
 * draft, deprecate) and the rows they write live apart. Nothing here opens a
 * transaction: the service still owns every write's boundary.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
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

namespace OCA\OpenRegister\Service\Flow;

use DateTime;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowVersion;
use OCA\OpenRegister\Db\FlowVersionMapperInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Builds a flow head's version rows and reads the graph a version pins.
 *
 * @spec openspec/specs/flow-definition-versioning/spec.md
 */
final class FlowVersionHead {
	/**
	 * The version rows.
	 *
	 * @var FlowVersionMapperInterface
	 */
	private readonly FlowVersionMapperInterface $versions;

	/**
	 * Where an unreadable graph is reported.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Constructor.
	 *
	 * @param FlowVersionRows   $rows The version rows, and the logger an unreadable graph is reported to.
	 * @param FlowDefinitionPin $pin  Pins and reads definition graphs.
	 */
	public function __construct(FlowVersionRows $rows, private readonly FlowDefinitionPin $pin) {
		$this->versions = $rows->versions;
		$this->logger   = $rows->logger;

	}//end __construct()

	/**
	 * The flow's head graph, in the shape the pin and the semantic version read.
	 *
	 * @param Flow $flow The flow.
	 *
	 * @return array<string, mixed> The graph.
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md
	 */
	public function graphOf(Flow $flow): array {
		return [
			'nodes' => ($flow->getNodes() ?? []),
			'edges' => ($flow->getEdges() ?? []),
			'limits' => ($flow->getLimits() ?? []),
			'executionMode' => (string)($flow->getExecutionMode() ?? Flow::MODE_ASYNC),
		];

	}//end graphOf()

	/**
	 * A new draft version row of the flow's current graph.
	 *
	 * @param Flow $flow    The flow to draft from.
	 * @param int  $version The draft's version number.
	 *
	 * @return FlowVersion
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md
	 */
	public function draftRow(Flow $flow, int $version): FlowVersion {
		$draft = $this->blankRow(flow: $flow, version: $version);
		$draft->setDefinitionHash((string)$this->pin->pin(flow: $this->graphOf(flow: $flow), flowId: (string)$flow->getUuid()));

		return $draft;
	}//end draftRow()

	/**
	 * The stored graph of a published version, or null when it cannot be read.
	 *
	 * 🔴 A FAILURE TO READ THE PREVIOUS GRAPH IS NOT A FAILURE TO PUBLISH. The
	 * definition row may have been pruned, and refusing would let a LABELLING
	 * feature block a release. A null graph is treated as no previous version
	 * at all, which yields the first version rather than a confident major
	 * nobody can check.
	 *
	 * @param FlowVersion|null $version The version to read.
	 *
	 * @return array<string, mixed>|null The graph, or null.
	 *
	 * @spec openspec/specs/flow-semantic-versions/spec.md#requirement-a-semantic-version-is-derived-at-publish-from-the-graph
	 */
	public function publishedGraphOf(?FlowVersion $version): ?array {
		if ($version === null) {
			return null;
		}

		$graph = $this->readPinnedGraph(version: $version);
		if (is_array($graph) === false) {
			return null;
		}

		return $graph;

	}//end publishedGraphOf()

	/**
	 * Read a version's pinned graph; a failed read is logged and reads as nothing.
	 *
	 * @param FlowVersion $version The version.
	 *
	 * @return array<string, mixed>|null The graph, or null.
	 */
	private function readPinnedGraph(FlowVersion $version): ?array {
		try {
			return $this->pin->graphFor($version->getDefinitionHash());
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[FlowVersionService] Could not read the previously published graph; '
					. 'the semantic version starts again: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
		}

		return null;
	}//end readPinnedGraph()

	/**
	 * The version row for the flow's head, creating it when it does not exist.
	 *
	 * A flow saved before versioning, or created without an explicit draft
	 * row, still has a head graph. This makes the row that names it rather
	 * than refusing — the alternative is an upgrade path where publishing an
	 * existing flow fails because of a row nobody ever asked for.
	 *
	 * @param Flow   $flow The flow.
	 * @param string $hash The hash of the head graph.
	 *
	 * @return FlowVersion The head's version row, unsaved changes included.
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md
	 */
	public function headVersionRow(Flow $flow, string $hash): FlowVersion {
		$flowId = (string)$flow->getUuid();
		$number = (int)($flow->getVersion() ?? 1);

		$existing = $this->versions->find(flowUuid: $flowId, version: $number);
		if ($existing !== null) {
			return $existing;
		}

		$version = $this->blankRow(flow: $flow, version: $number);
		$version->setDefinitionHash($hash);

		return $version;

	}//end headVersionRow()

	/**
	 * A new, unsaved draft row of the flow, without its definition hash.
	 *
	 * @param Flow $flow    The flow.
	 * @param int  $version The row's version number.
	 *
	 * @return FlowVersion
	 */
	private function blankRow(Flow $flow, int $version): FlowVersion {
		$row = new FlowVersion();
		$row->setFlowUuid((string)$flow->getUuid());
		$row->setVersion($version);
		$row->setStatus(FlowVersion::STATUS_DRAFT);
		$row->setOwner($flow->getOwner());
		$row->setOrganisation($flow->getOrganisation());
		$row->setCreated(new DateTime());

		return $row;

	}//end blankRow()
}//end class
