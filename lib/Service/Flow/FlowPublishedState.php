<?php

/**
 * Reads the published state of a flow for FlowVersionService.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowVersion;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The published-state half of {@see FlowVersionService}, split out of it.
 */
class FlowPublishedState {

	/**
	 * Constructor.
	 *
	 * @param FlowDefinitionPin $pin    Reads a pinned graph by its definition hash.
	 * @param LoggerInterface   $logger Logger.
	 */
	public function __construct(
		private readonly FlowDefinitionPin $pin,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether a person holds the flow, so a shipped update must wait on the head: they published
	 * the live version, or they have a draft open. The reason is logged.
	 *
	 * @param Flow        $flow      The flow.
	 * @param FlowVersion $published Its published version.
	 *
	 * @return bool True when the shipped update is not published.
	 */
	public function shippedUpdateHeld(Flow $flow, FlowVersion $published): bool {
		$flowId = (string)$flow->getUuid();
		if ((string)($published->getPublishedBy() ?? '') !== '') {
			return $this->held(
				message: '[FlowVersionService] Flow "' . $flowId . '" has a version published by '
					. $published->getPublishedBy() . '; the shipped update stays on the head until a person publishes it.'
			);
		}

		if ($flow->getLifecycleStatus() !== FlowVersion::STATUS_PUBLISHED) {
			return $this->held(
				message: '[FlowVersionService] Flow "' . $flowId . '" has an open draft; the shipped update is not published over it.'
			);
		}

		return false;
	}//end shippedUpdateHeld()

	/**
	 * Log why a shipped update is held back.
	 *
	 * @param string $message Why.
	 *
	 * @return true Always: the update is held.
	 */
	private function held(string $message): bool {
		$this->logger->info(message: $message);
		return true;
	}//end held()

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
	 * Whether a head graph is publishable and differs from the published version's.
	 *
	 * @param array       $graph     The head's graph.
	 * @param FlowVersion $published The flow's published version.
	 *
	 * @return bool True when the head holds a different, canonicalisable graph.
	 */
	public function headDiffersFrom(array $graph, FlowVersion $published): bool {
		$canonical = $this->pin->canonicalise(flow: $graph);

		return $canonical !== null && $canonical['hash'] !== $published->getDefinitionHash();
	}//end headDiffersFrom()
}//end class
