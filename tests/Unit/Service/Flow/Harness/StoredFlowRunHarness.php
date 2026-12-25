<?php

/**
 * End-to-end harness for a stored flow run with parallel streams.
 *
 * Runs a flow document through the real engine, the real stream walk and the
 * real firing commit, over one persisted run row and in-memory stream, step
 * and claim rows. A run is advanced pass by pass, the way the worker does,
 * until it settles, so what a test sees is what a stored run records: the
 * steps per node with their item counts, the streams, the final marking and
 * the items each step received.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-24-flow-token-semantics/specs/flow-token-semantics/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Harness;

use OCA\OpenRegister\Db\FlowClaimMapper;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunStep;
use OCA\OpenRegister\Db\FlowRunStepMapper;
use OCA\OpenRegister\Db\FlowStream;
use OCA\OpenRegister\Db\FlowStreamMapper;
use OCA\OpenRegister\Service\Flow\FiringClaim;
use OCA\OpenRegister\Service\Flow\FlowDefinitionBuilder;
use OCA\OpenRegister\Service\Flow\FlowEngine;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowPlaceClaims;
use OCA\OpenRegister\Service\Flow\FlowRunCommit;
use OCA\OpenRegister\Service\Flow\FlowRunCommitRows;
use OCA\OpenRegister\Service\Flow\FlowRunMarkingStore;
use OCA\OpenRegister\Service\Flow\FlowRunOrigin;
use OCA\OpenRegister\Service\Flow\FlowRunStart;
use OCA\OpenRegister\Service\Flow\FlowStepDispatcher;
use OCA\OpenRegister\Service\Flow\FlowStreamWalk;
use OCA\OpenRegister\Service\Flow\FlowStreamWalkLimits;
use OCA\OpenRegister\Service\Flow\FlowStreamWalkParts;
use OCA\OpenRegister\Tests\Unit\Db\FluentQueryBuilderTrait;
use OCP\EventDispatcher\IEventDispatcher;
use Psr\Log\NullLogger;
use stdClass;

/**
 * Advances a stored run of a flow pass by pass and records what it wrote.
 *
 * Use it from a TestCase: the in-memory rows are PHPUnit mocks.
 */
trait StoredFlowRunHarness {
	use FluentQueryBuilderTrait;

	/**
	 * The persisted run row.
	 */
	private FlowRun $storedRun;

	/**
	 * The run row as last written, shared by every pass.
	 */
	private ?HarnessRunMapper $storedRuns = null;

	/**
	 * The stream rows by id.
	 *
	 * @var array<string, FlowStream>
	 */
	private array $storedStreams = [];

	/**
	 * Every step row the commits wrote, in order.
	 *
	 * @var array<int, FlowRunStep>
	 */
	private array $storedSteps = [];

	/**
	 * The status every pass ended in, in order.
	 *
	 * @var array<int, string>
	 */
	private array $passStatuses = [];

	/**
	 * Run a flow as a stored run until it settles.
	 *
	 * A pass that ends `queued` is followed by another pass, as the worker
	 * would. A pass that ends suspended is followed by another pass only when
	 * `$onSuspend` (given the pass number) returns true, as a wake-up would.
	 *
	 * @param array              $flow       The flow document.
	 * @param FlowStepDispatcher $dispatcher The step dispatcher.
	 * @param array              $items      The trigger's items (plain JSON records).
	 * @param callable|null      $onSuspend  Decides whether a suspended run wakes.
	 * @param int                $maxPasses  The most passes to run.
	 *
	 * @return string The run's final status.
	 */
	private function runStored(array $flow, FlowStepDispatcher $dispatcher, array $items, ?callable $onSuspend = null, int $maxPasses = 10): string {
		$this->storedRun = new FlowRun();
		$this->storedRun->setId(1);
		$this->storedRun->setUuid('stored-run-1');
		$this->storedRun->setFlowId((string)($flow['id'] ?? 'flow'));
		$this->storedRun->setStatus(FlowRun::STATUS_RUNNING);
		$this->storedRun->setFirings(0);
		$this->storedStreams = [];
		$this->storedSteps   = [];
		$this->passStatuses  = [];
		$this->storedRuns    = null;

		$seed   = array_map(static fn (array $json): array => FlowItems::item(json: $json), $items);
		$status = FlowRun::STATUS_RUNNING;
		for ($pass = 1; $pass <= $maxPasses; $pass++) {
			$result = (new FlowEngine(new FlowDefinitionBuilder(), new NullLogger()))->run(
				start: (new FlowRunStart(
					flow: $flow,
					store: new FlowRunMarkingStore(run: $this->storedRun),
					subject: new stdClass(),
					dispatcher: $dispatcher
				))->withStreams(streams: $this->storedWalk(owner: 'pass-' . $pass)),
				origin: new FlowRunOrigin(items: $seed)
			);
			$status = (string)$result['status'];
			$this->passStatuses[] = $status;
			$wakes = $status === FlowRun::STATUS_SUSPENDED && $onSuspend !== null && $onSuspend($pass) === true;
			if ($status !== FlowRun::STATUS_QUEUED && $wakes === false) {
				break;
			}
		}

		return $status;
	}//end runStored()

	/**
	 * A stream walk over the real commit and in-memory rows.
	 *
	 * @param string $owner The pass owner token.
	 *
	 * @return FlowStreamWalk The walk.
	 */
	private function storedWalk(string $owner): FlowStreamWalk {
		$db   = $this->connectionWith();
		$this->storedRuns ??= new HarnessRunMapper(db: $db, dispatcher: $this->createMock(IEventDispatcher::class), row: $this->storedRun);
		$runs = $this->storedRuns;

		$streams = $this->createMock(FlowStreamMapper::class);
		$streams->method('findByRun')->willReturnCallback(function (): array {
			$list = array_values($this->storedStreams);
			usort($list, static fn (FlowStream $a, FlowStream $b): int => strcmp((string)$a->getOrdinalPath(), (string)$b->getOrdinalPath()));
			return $list;
		});
		$streams->method('findByRunAndStream')->willReturnCallback(fn (string $runUuid, string $streamId): ?FlowStream => ($this->storedStreams[$streamId] ?? null));
		$keep = function (FlowStream $stream): FlowStream {
			$this->storedStreams[(string)$stream->getStreamId()] = $stream;
			return $stream;
		};
		$streams->method('insert')->willReturnCallback($keep);
		$streams->method('update')->willReturnCallback($keep);
		$streams->method('allocateNextSequence')->willReturnCallback(function (string $runUuid, string $streamId): int {
			$stream = ($this->storedStreams[$streamId] ?? null);
			if ($stream === null) {
				return 0;
			}

			$next = (int)$stream->getNextSequence();
			$stream->setNextSequence(($next + 1));
			return $next;
		});

		$claims = $this->createMock(FlowClaimMapper::class);
		$claims->method('findByRun')->willReturn([]);
		$claims->method('release')->willReturn(0);
		$claims->method('releaseByOwner')->willReturn(0);

		$steps = $this->createMock(FlowRunStepMapper::class);
		$steps->method('highestSequence')->willReturnCallback(fn (): int => count($this->storedSteps));
		$steps->method('insert')->willReturnCallback(function (FlowRunStep $step): FlowRunStep {
			$this->storedSteps[] = $step;
			return $step;
		});

		$commit = new FlowRunCommit(
			db: $db,
			rows: new FlowRunCommitRows(runs: $runs, streams: $streams, claims: $claims, steps: $steps),
			logger: new NullLogger()
		);

		$places = $this->createMock(FlowPlaceClaims::class);
		$places->method('claim')->willReturnCallback(static function (FiringClaim $firing): array {
			$claimed = $firing->places;
			sort($claimed, SORT_STRING);
			return $claimed;
		});

		return new FlowStreamWalk(
			run: $this->storedRun,
			parts: new FlowStreamWalkParts(claims: $places, commit: $commit, streamMapper: $streams),
			limits: new FlowStreamWalkLimits(owner: $owner)
		);
	}//end storedWalk()

	/**
	 * How often each node fired, read from the stored steps.
	 *
	 * @return array<string, int> Node id => firings.
	 */
	private function storedFirings(): array {
		$counts = [];
		foreach ($this->storedSteps as $step) {
			$node = (string)$step->getNodeId();
			$counts[$node] = (($counts[$node] ?? 0) + 1);
		}

		return $counts;
	}//end storedFirings()

	/**
	 * The stored run's final marking, without the end places (a token there
	 * is a branch that finished).
	 *
	 * @return array<string, int> Place => tokens.
	 */
	private function storedMarking(): array {
		$marking = (array)($this->storedRuns?->stored()->getMarking() ?? []);

		return array_filter($marking, static fn (string $place): bool => str_starts_with($place, 'end:') === false, ARRAY_FILTER_USE_KEY);
	}//end storedMarking()

	/**
	 * The streams that did not end, apart from those standing on an end place
	 * (a stream that reached the end of its branch keeps that place).
	 *
	 * @return array<int, string> Their places.
	 */
	private function liveStreamPlaces(): array {
		$places = [];
		foreach ($this->storedStreams as $stream) {
			$place = (string)$stream->getPlace();
			if ($stream->isTerminal() === false && str_starts_with($place, 'end:') === false) {
				$places[] = $place;
			}
		}

		return $places;
	}//end liveStreamPlaces()
}//end trait
