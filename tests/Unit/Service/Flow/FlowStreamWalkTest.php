<?php

/**
 * FlowStreamWalk: token-to-stream assignment, round-robin scheduling, claim
 * bookkeeping and the in-memory picture after commits, over mocked claims,
 * commit path and stream rows.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-independent-branches-of-one-run-must-advance-independently
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use DateTime;
use OCA\OpenRegister\Service\Flow\FlowRunEnding;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowStream;
use OCA\OpenRegister\Db\FlowStreamMapper;
use OCA\OpenRegister\Service\Flow\FlowFiring;
use OCA\OpenRegister\Service\Flow\FlowFiringResult;
use OCA\OpenRegister\Service\Flow\FlowPassFiring;
use OCA\OpenRegister\Service\Flow\ClaimPass;
use OCA\OpenRegister\Service\Flow\FiringClaim;
use OCA\OpenRegister\Service\Flow\FlowPlaceClaims;
use OCA\OpenRegister\Service\Flow\FlowRunCommit;
use OCA\OpenRegister\Service\Flow\FlowRunValues;
use OCA\OpenRegister\Service\Flow\FlowStreamHalt;
use OCA\OpenRegister\Service\Flow\FlowStreamWalk;
use OCA\OpenRegister\Service\Flow\FlowStreamWalkLimits;
use OCA\OpenRegister\Service\Flow\FlowStreamWalkParts;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Workflow\Transition;

/**
 * The walk's bookkeeping.
 */
class FlowStreamWalkTest extends TestCase {

	private FlowRun $run;

	private FlowPlaceClaims&MockObject $claims;

	private FlowRunCommit&MockObject $commit;

	private FlowStreamMapper&MockObject $streams;

	/** @var array<int, FlowStream> */
	private array $rows = [];

	protected function setUp(): void {
		parent::setUp();
		$this->run = new FlowRun();
		$this->run->setUuid('run-1');
		$this->run->setFirings(3);
		$this->claims = $this->createMock(FlowPlaceClaims::class);
		$this->commit = $this->createMock(FlowRunCommit::class);
		$this->streams = $this->createMock(FlowStreamMapper::class);
		$this->streams->method('findByRun')->willReturnCallback(fn (): array => $this->rows);
	}//end setUp()

	/**
	 * A stream row.
	 *
	 * @param string $id The id.
	 * @param string $path The ordinal path.
	 * @param string|null $place The place.
	 * @param string $status The status.
	 *
	 * @return FlowStream The row.
	 */
	private function row(string $id, string $path, ?string $place, string $status = FlowRun::STATUS_RUNNING): FlowStream {
		$row = new FlowStream();
		$row->setRunUuid('run-1');
		$row->setStreamId($id);
		$row->setOrdinalPath($path);
		$row->setPlace($place);
		$row->setStatus($status);

		return $row;
	}//end row()

	/**
	 * The walk under test.
	 *
	 * @param string|null $only Restrict to one stream.
	 * @param int|null $budget A firing budget.
	 *
	 * @return FlowStreamWalk The walk.
	 */
	private function walk(?string $only = null, ?int $budget = null): FlowStreamWalk {
		return new FlowStreamWalk(
			run: $this->run,
			parts: new FlowStreamWalkParts(claims: $this->claims, commit: $this->commit, streamMapper: $this->streams),
			limits: new FlowStreamWalkLimits(owner: 'pass-1', runCap: null, onlyStream: $only, budget: $budget)
		);
	}//end walk()

	public function testAFreshRunMintsARootForItsSingleTokenInMemory(): void {
		$walk = $this->walk();
		$walk->begin(marking: ['start' => 1]);

		$root = FlowRunValues::streamIdFor(runUuid: 'run-1', path: FlowStream::ROOT_PATH);
		$this->assertSame($root, $walk->nextStream());
		$this->assertSame('start', $walk->placeOf(id: $root));
		$this->assertSame(FlowStream::ROOT_PATH, $walk->pathOf(id: $root));
		$this->assertSame($this->run, $walk->run());
		$this->assertSame(3, $walk->firings());
	}//end testAFreshRunMintsARootForItsSingleTokenInMemory()

	public function testUnassignedTokensBecomeRootChildrenInSortedPlaceOrder(): void {
		// A pre-stream run resumed with two tokens and no rows: the back-fill's
		// rule, so the two agree.
		$walk = $this->walk();
		$walk->begin(marking: ['zeta' => 1, 'alpha' => 1]);

		$root = FlowRunValues::streamIdFor(runUuid: 'run-1', path: '0001');
		$child = FlowRunValues::streamIdFor(runUuid: 'run-1', path: '0001.0002');
		$this->assertSame('alpha', $walk->placeOf(id: $root));
		$this->assertSame('zeta', $walk->placeOf(id: $child));
		$this->assertSame('0001.0002', $walk->pathOf(id: $child));
	}//end testUnassignedTokensBecomeRootChildrenInSortedPlaceOrder()

	public function testPersistedStreamsKeepTheirPlacesAndTerminalOnesAreIgnored(): void {
		$this->rows = [
			$this->row('a', '0001.0001', 'p1'),
			$this->row('b', '0001.0002', 'p2', FlowRun::STATUS_SUSPENDED),
			$this->row('done', '0001.0003', 'p3', FlowRun::STATUS_COMPLETED),
		];
		$walk = $this->walk();
		$walk->begin(marking: ['p1' => 1, 'p2' => 1]);

		// Round-robin in ordinal order; the suspended stream is eligible again
		// (the run was woken), the completed one is not a stream any more.
		$this->assertSame('a', $walk->nextStream());
		$this->assertSame('b', $walk->nextStream());
		$this->assertSame('a', $walk->nextStream());
		$this->assertNull($walk->placeOf(id: 'done'));
		$this->assertSame(['b'], $walk->streamsOn(places: ['p2', 'p9'], except: 'a'));
	}//end testPersistedStreamsKeepTheirPlacesAndTerminalOnesAreIgnored()

	public function testExhaustedParkedAndRefusedStreamsLeaveTheRotation(): void {
		$this->rows = [$this->row('a', '0001.0001', 'p1'), $this->row('b', '0001.0002', 'p2'), $this->row('c', '0001.0003', 'p3')];
		$walk = $this->walk();
		$walk->begin(marking: ['p1' => 1, 'p2' => 1, 'p3' => 1]);

		$walk->exhaust(id: 'a');
		$this->claims->method('claim')->willReturn(null);
		$this->assertNull($walk->claim(id: 'b', transition: new Transition('T', ['p2'], ['q'])));
		$this->commit->method('closeStream')->willReturn([]);
		$walk->park(halt: (new FlowStreamHalt(streamId: 'c', claimed: ['p3'], enabled: false))->because(reason: 'timer'), resumeAt: new DateTime('+1 hour'));

		$this->assertNull($walk->nextStream());
	}//end testExhaustedParkedAndRefusedStreamsLeaveTheRotation()

	public function testOnlyStreamAndBudgetScopeAnInRequestAdvance(): void {
		$this->rows = [$this->row('a', '0001.0001', 'p1'), $this->row('b', '0001.0002', 'p2')];
		$walk = $this->walk(only: 'b', budget: 1);
		$walk->begin(marking: ['p1' => 1, 'p2' => 1]);

		$this->assertSame('b', $walk->nextStream());
		$this->assertSame('b', $walk->nextStream());
		$this->assertFalse($walk->budgetSpent());

		$this->commit->method('commitFiring')->willReturnCallback(
			fn (FlowRun $run, FlowPassFiring $firing): FlowFiringResult => new FlowFiringResult(
				marking: ['p1' => 1, 'q' => 1],
				placeItems: [],
				streams: [$this->row('a', '0001.0001', 'p1'), $this->row('b', '0001.0002', 'q')],
				firings: 4
			)
		);
		$walk->commitFiring(firing: (new FlowFiring(streamId: 'b', transition: 'T', froms: ['p2'], taken: ['q']))->withPlaceItems(placeItems: ['q' => []])->withClaimedPlaces(claimedPlaces: ['p2', 'q'])->withLogEntry(logEntry: ['status' => 'completed'], enabledAfter: false));

		$this->assertTrue($walk->budgetSpent());
		$this->assertSame('q', $walk->placeOf(id: 'b'));
	}//end testOnlyStreamAndBudgetScopeAnInRequestAdvance()

	public function testAClaimIsTakenOnFromsUnionTosWithThePassOwner(): void {
		$this->rows = [$this->row('a', '0001', 'p1')];
		$walk = $this->walk();
		$walk->begin(marking: ['p1' => 1]);

		$this->claims->expects($this->once())->method('claim')
			->with(
				$this->equalTo(new FiringClaim(runUuid: 'run-1', streamId: 'a', transition: 'T', places: ['p1', 'q'])),
				$this->equalTo(new ClaimPass(owner: 'pass-1', runCap: null))
			)
			->willReturn(['p1', 'q']);
		$this->assertSame(['p1', 'q'], $walk->claim(id: 'a', transition: new Transition('T', ['p1'], ['q'])));

		$this->claims->expects($this->once())->method('release')->with('run-1', ['p1', 'q']);
		$walk->release(places: ['p1', 'q']);
	}//end testAClaimIsTakenOnFromsUnionTosWithThePassOwner()

	public function testACommitHandsTheFiringsDescriptorAndReReadsTheStreamPicture(): void {
		$this->rows = [$this->row('a', '0001', 's')];
		$walk = $this->walk();
		$walk->begin(marking: ['s' => 1]);

		$captured = null;
		$owner    = null;
		$this->commit->method('commitFiring')->willReturnCallback(
			function (FlowRun $run, FlowPassFiring $firing) use (&$captured, &$owner): FlowFiringResult {
				$captured = $firing->firing;
				$owner    = $firing->owner;
				return new FlowFiringResult(
					marking: ['x' => 1, 'y' => 1],
					placeItems: ['x' => [], 'y' => []],
					streams: [
						$this->row('a', '0001', null, FlowRun::STATUS_COMPLETED),
						$this->row('a1', '0001.0001', 'x', FlowRun::STATUS_QUEUED),
						$this->row('a2', '0001.0002', 'y', FlowRun::STATUS_QUEUED),
					],
					firings: 4
				);
			}
		);

		$walk->exhaust(id: 'a');
		$firing = (new FlowFiring(streamId: 'a', transition: 'split', froms: ['s'], taken: ['x', 'y']))
			->withPlaceItems(placeItems: ['x' => [['json' => 1]], 'y' => [['json' => 2]]])
			->withClaimedPlaces(claimedPlaces: ['s', 'x', 'y'])
			->withLogEntry(logEntry: ['transition' => 'split', 'status' => 'completed'], enabledAfter: true);
		$result = $walk->commitFiring(firing: $firing);

		$this->assertSame('pass-1', $owner, 'the commit carries the pass token as the owner');
		$this->assertInstanceOf(FlowFiring::class, $captured);
		$this->assertSame('0001', $captured->getStreamPath());
		$this->assertSame(['s'], $captured->froms);
		$this->assertSame(['x', 'y'], $captured->taken);
		$this->assertSame([['json' => 1]], $captured->getItemsByPlace()['x']);
		$this->assertSame(4, $result->firings);
		// The picture is the commit's: the carrier is gone, the children are live
		// in ordinal order, and a commit clears the exhausted set.
		$this->assertSame('a1', $walk->nextStream());
		$this->assertSame('a2', $walk->nextStream());
		$this->assertSame('x', $walk->placeOf(id: 'a1'));
	}//end testACommitHandsTheFiringsDescriptorAndReReadsTheStreamPicture()

	public function testWorkRemainsIgnoresTransitionsOnlyParkedStreamsKeepEnabled(): void {
		$this->rows = [$this->row('a', '0001.0001', 'wait'), $this->row('b', '0001.0002', 'work')];
		$walk = $this->walk();
		$walk->begin(marking: ['wait' => 1, 'work' => 1]);
		$this->commit->method('closeStream')->willReturn([]);

		$onWait = new Transition('wait', ['wait'], ['after-wait']);
		$onWork = new Transition('work', ['work'], ['after-work']);

		$this->assertTrue($walk->workRemains(transitions: [$onWait, $onWork]));
		$walk->park(halt: (new FlowStreamHalt(streamId: 'a', claimed: ['wait', 'after-wait'], enabled: true))->because(reason: 'signal'), resumeAt: null);
		$this->assertTrue($walk->workRemains(transitions: [$onWait, $onWork]));
		$this->assertFalse($walk->workRemains(transitions: [$onWait]));
	}//end testWorkRemainsIgnoresTransitionsOnlyParkedStreamsKeepEnabled()

	public function testEndStreamAndFinalizeDelegateToTheCommitPath(): void {
		$this->rows = [$this->row('a', '0001', 'p')];
		$walk = $this->walk();
		$walk->begin(marking: ['p' => 1]);

		$this->commit->expects($this->once())->method('closeStream')->willReturn([]);
		$walk->endStream(halt: (new FlowStreamHalt(streamId: 'a', claimed: ['p'], enabled: false))->because(reason: 'boom'), status: FlowRun::STATUS_FAILED);
		$this->assertNull($walk->nextStream());

		$this->commit->expects($this->once())->method('end')
			->with(
				$this->run,
				$this->callback(static fn (FlowRunEnding $ending): bool => $ending->owner === 'pass-1' && $ending->enabled === false && $ending->forcedTerminal === FlowRun::STATUS_FAILED)
			)
			->willReturn(FlowRun::STATUS_FAILED);
		$this->assertSame(FlowRun::STATUS_FAILED, $walk->finalize(enabled: false, forcedTerminal: FlowRun::STATUS_FAILED));
	}//end testEndStreamAndFinalizeDelegateToTheCommitPath()

	/**
	 * A completion scoped to one stream never offers the sibling to the walk.
	 *
	 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-a-completions-advance-budget-must-apply-to-the-completing-branch
	 *
	 * @e2e exclude no screen: the in-request advance runs inside the flow engine; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Flow\FlowStreamWalkTest::testApprovingOneBranchNeverOffersTheSiblingToTheWalk
	 */
	public function testApprovingOneBranchNeverOffersTheSiblingToTheWalk(): void {
		$this->rows = [$this->row('a', '0001.0001', 'p1'), $this->row('b', '0001.0002', 'p2')];
		$walk = $this->walk(only: 'b', budget: 5);
		$walk->begin(marking: ['p1' => 1, 'p2' => 1]);

		$offered = [];
		for ($i = 0; $i < 6; $i++) {
			$offered[] = $walk->nextStream();
		}

		// Only the completing branch is ever offered; the sibling mid remote call is not.
		$this->assertSame(['b', 'b', 'b', 'b', 'b', 'b'], $offered);
		$this->assertSame('p1', $walk->placeOf(id: 'a'));
		$this->assertSame(0, $walk->firings() - 3);
	}//end testApprovingOneBranchNeverOffersTheSiblingToTheWalk()

	/**
	 * A refused claim ends the advance without waiting, leaving the work to the queue.
	 *
	 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-a-firing-must-exclusively-claim-every-place-it-touches
	 *
	 * @e2e exclude no screen: place claims run inside the flow engine; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Flow\FlowStreamWalkTest::testAContendedPlaceEndsTheAdvanceInsteadOfBlocking
	 */
	public function testAContendedPlaceEndsTheAdvanceInsteadOfBlocking(): void {
		$this->rows = [$this->row('a', '0001.0001', 'p1'), $this->row('b', '0001.0002', 'p2')];
		$walk = $this->walk(only: 'b', budget: 5);
		$walk->begin(marking: ['p1' => 1, 'p2' => 1]);
		$transition = new Transition('T', ['p2'], ['q']);

		// A sibling holds a place the next firing needs: the claim answers null at once, asked exactly once.
		$this->claims->expects($this->once())->method('claim')->willReturn(null);
		$this->assertSame('b', $walk->nextStream());
		$this->assertNull($walk->claim(id: 'b', transition: $transition));

		// The request returns: no stream is offered again (no waiting, no retry loop) ...
		$this->assertNull($walk->nextStream());
		// ... and the transition stays enabled, so the run is left queued for the worker.
		$this->assertTrue($walk->workRemains(transitions: [$transition]));
	}//end testAContendedPlaceEndsTheAdvanceInsteadOfBlocking()
}//end class
