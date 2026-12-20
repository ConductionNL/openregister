<?php

/**
 * Finds the stream of a run that stands parked on a node.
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
 * @spec openspec/specs/flow-user-task-node/spec.md#requirement-the-advance-budget-says-how-far-a-completion-may-push-the-run
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\FlowStreamMapperInterface;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The live stream whose token stands on a node, for FlowTaskBridge's in-request continuation.
 *
 * @spec openspec/specs/flow-user-task-node/spec.md#requirement-the-advance-budget-says-how-far-a-completion-may-push-the-run
 */
final class FlowParkedStream {

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Supplies the stream mapper, which may be absent.
	 * @param LoggerInterface    $logger    Logs why no stream was found.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The live stream parked on a node, or null (logged) when none stands there: a run
	 * whose stream rows predate the node is left due for the worker.
	 *
	 * @param string $runUuid The run.
	 * @param string $nodeId  The node the task was raised by.
	 *
	 * @return string|null The stream id.
	 *
	 * @spec openspec/specs/flow-user-task-node/spec.md#requirement-the-advance-budget-says-how-far-a-completion-may-push-the-run
	 */
	public function onNode(string $runUuid, string $nodeId): ?string {
		$streamId = $this->streamParkedOn(runUuid: $runUuid, nodeId: $nodeId);
		if ($streamId === null) {
			$this->logger->info(
				message: '[FlowTaskBridge] No stream of run ' . $runUuid . ' stands on node ' . $nodeId
					. '; the run is due and the worker continues it.',
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
		}

		return $streamId;
	}//end onNode()

	/**
	 * The live stream whose token stands on a node's input place, if any.
	 *
	 * A node's shared input place IS its id ({@see FlowGraph::inPlace()}), and
	 * a stream that parked on a user-task node was parked with that place. A
	 * join's per-edge places start with the id and the join marker. Null when
	 * no non-terminal stream stands there: a run whose streams predate the
	 * node, or a marking the stream layer never saw.
	 *
	 * @param string $runUuid The run.
	 * @param string $nodeId  The node.
	 *
	 * @return string|null The stream id.
	 */
	private function streamParkedOn(string $runUuid, string $nodeId): ?string {
		if ($nodeId === '') {
			return null;
		}

		$streams = $this->streamsOfRun(runUuid: $runUuid);
		if ($streams === null) {
			return null;
		}

		return self::liveStreamOn(streams: $streams, nodeId: $nodeId);
	}//end streamParkedOn()

	/**
	 * The run's streams, or null (logged) when the stream layer is not available.
	 *
	 * @param string $runUuid The run.
	 *
	 * @return array<int, mixed>|null
	 */
	private function streamsOfRun(string $runUuid): ?array {
		try {
			return $this->container->get(FlowStreamMapperInterface::class)->findByRun(runUuid: $runUuid);
		} catch (Throwable $unavailable) {
			$this->logger->debug(
				message: '[FlowTaskBridge] The stream layer is not available: ' . $unavailable->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);

			return null;
		}
	}//end streamsOfRun()

	/**
	 * The id of the first live stream standing on the node or on one of its joins.
	 *
	 * @param array<int, mixed> $streams The run's streams.
	 * @param string            $nodeId  The node.
	 *
	 * @return string|null
	 */
	private static function liveStreamOn(array $streams, string $nodeId): ?string {
		foreach ($streams as $stream) {
			if ($stream->isTerminal() === true) {
				continue;
			}

			if (self::standsOn(place: (string)$stream->getPlace(), nodeId: $nodeId) === true) {
				return (string)$stream->getStreamId();
			}
		}

		return null;
	}//end liveStreamOn()

	/**
	 * Whether a stream's place is the node or one of its joins.
	 *
	 * @param string $place  The stream's place.
	 * @param string $nodeId The node.
	 *
	 * @return bool
	 */
	private static function standsOn(string $place, string $nodeId): bool {
		return $place === $nodeId || str_starts_with($place, $nodeId . FlowGraph::PLACE_JOIN) === true;
	}//end standsOn()

}//end class
