<?php

/**
 * flow-parallel-streams 8.1: the concurrency properties, driven through two real
 * database connections.
 *
 * The unit tests (FlowRunCommitTest, FlowPlaceClaimsTest) prove the algorithm
 * against in-memory rows. This proves it against the database that enforces it:
 * the claim table's unique index on (run_uuid, place) and the run row's
 * `SELECT ... FOR UPDATE`. Worker A and worker B each get their OWN connection,
 * their own mappers, their own FlowPlaceClaims and FlowRunCommit, so a value one
 * of them read is never handed to the other through PHP memory.
 *
 * The interleavings are the ones in design.md: B's commit completes before A
 * takes the run lock (Decision 3, t=1..24), so one PHP process can drive them
 * in order without a lock wait.
 *
 * Needs an installed Nextcloud (OPENREGISTER_TEST_NC_ROOT, or the app mounted in
 * a server tree) on MariaDB/MySQL or PostgreSQL; skipped otherwise.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/changes/flow-parallel-streams/specs/flow-parallel-streams/spec.md#requirement-a-firing-must-exclusively-claim-every-place-it-touches
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Integration\Flow;

use OC\DB\ConnectionAdapter;
use OC\DB\ConnectionFactory;
use OC\SystemConfig;
use OCA\OpenRegister\Db\FlowClaimMapper;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunMapper;
use OCA\OpenRegister\Db\FlowRunStep;
use OCA\OpenRegister\Db\FlowRunStepMapper;
use OCA\OpenRegister\Db\FlowStream;
use OCA\OpenRegister\Db\FlowStreamMapper;
use OCA\OpenRegister\Service\Flow\ClaimPass;
use OCA\OpenRegister\Service\Flow\FiringClaim;
use OCA\OpenRegister\Service\Flow\FlowFiring;
use OCA\OpenRegister\Service\Flow\FlowPassFiring;
use OCA\OpenRegister\Service\Flow\FlowPlaceClaims;
use OCA\OpenRegister\Service\Flow\FlowRunCommit;
use OCA\OpenRegister\Service\Flow\FlowRunCommitRows;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\ICacheFactory;
use OCP\IDBConnection;
use OCP\Server;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * One worker: its own connection and everything built on it.
 */
final class RealWorker {

	public readonly FlowPlaceClaims $claims;

	public readonly FlowRunCommit $commit;

	public readonly FlowRunMapper $runs;

	public function __construct(public readonly IDBConnection $db, public readonly string $owner) {
		$this->runs   = new FlowRunMapper($db);
		$claimMapper  = new FlowClaimMapper($db);
		$this->claims = new FlowPlaceClaims(claims: $claimMapper, db: $db, logger: new NullLogger());
		$this->commit = new FlowRunCommit(
			db: $db,
			rows: new FlowRunCommitRows(runs: $this->runs, streams: new FlowStreamMapper($db), claims: $claimMapper, steps: new FlowRunStepMapper($db)),
			logger: new NullLogger()
		);
	}

	/** Claim a firing's places; the claimed list, or null when refused. */
	public function claim(string $runUuid, string $stream, string $transition, array $places): ?array {
		return $this->claims->claim(
			firing: new FiringClaim(runUuid: $runUuid, streamId: $stream, transition: $transition, places: $places),
			pass: new ClaimPass(owner: $this->owner)
		);
	}

	/** Commit a firing from THIS worker's own read of the run row. */
	public function commit(string $runUuid, FlowFiring $firing): void {
		$run = $this->runs->findByUuid($runUuid);
		$this->commit->commitFiring(run: $run, firing: new FlowPassFiring(firing: $firing, owner: $this->owner));
	}
}

class FlowParallelStreamsRealConnectionsTest extends TestCase {

	private IDBConnection $first;

	private IDBConnection $second;

	private RealWorker $workerA;

	private RealWorker $workerB;

	private string $runUuid;

	protected function setUp(): void {
		parent::setUp();
		if (class_exists(\OC::class) === false || isset(\OC::$server) === false || class_exists(ConnectionFactory::class) === false) {
			$this->markTestSkipped('Needs an installed Nextcloud: two real connections cannot be faked.');
		}

		$this->first = Server::get(IDBConnection::class);
		if ($this->first->getDatabaseProvider() === IDBConnection::PLATFORM_SQLITE) {
			$this->markTestSkipped('SQLite serialises writers per file; the properties are about row locks and a unique index.');
		}

		$config  = Server::get(SystemConfig::class);
		$factory = new ConnectionFactory($config, Server::get(ICacheFactory::class));
		$this->second = new ConnectionAdapter($factory->getConnection((string)$config->getValue('dbtype', 'sqlite'), []));

		$this->workerA = new RealWorker(db: $this->first, owner: 'it-A-' . bin2hex(random_bytes(4)));
		$this->workerB = new RealWorker(db: $this->second, owner: 'it-B-' . bin2hex(random_bytes(4)));
		$this->runUuid = 'it-fps-' . bin2hex(random_bytes(8));
	}

	protected function tearDown(): void {
		if (isset($this->runUuid) === true && isset($this->first) === true) {
			foreach (['openregister_flow_claims', 'openregister_flow_steps', 'openregister_flow_streams', 'openregister_flow_runs'] as $table) {
				$column = $table === 'openregister_flow_runs' ? 'uuid' : 'run_uuid';
				$qb = $this->first->getQueryBuilder();
				$qb->delete($table)->where($qb->expr()->eq($column, $qb->createNamedParameter($this->runUuid)))->executeStatement();
			}
		}
		parent::tearDown();
	}

	/** Seed the run row and one stream per marked place, through worker A's connection. */
	private function seedRun(array $marking, array $streams): void {
		$run = new FlowRun();
		$run->setUuid($this->runUuid);
		$run->setFlowId('it-flow');
		$run->setStatus(FlowRun::STATUS_RUNNING);
		$run->setMarking($marking);
		$run->setPlaceItems([]);
		$run->setFirings(0);
		$this->workerA->runs->insert($run);

		$mapper = new FlowStreamMapper($this->first);
		foreach ($streams as $id => [$path, $place]) {
			$stream = new FlowStream();
			$stream->setRunUuid($this->runUuid);
			$stream->setStreamId($id);
			$stream->setOrdinalPath($path);
			$stream->setPlace($place);
			$stream->setStatus(FlowRun::STATUS_RUNNING);
			$stream->setNextSequence(1);
			$mapper->insert($stream);
		}
	}

	/** A firing on a stream, its taken places carrying the transition's name. */
	private function firing(string $stream, string $transition, array $froms, array $taken, bool $enabledAfter = false): FlowFiring {
		$items = [];
		foreach ($taken as $to) {
			$items[$to] = [['json' => ['via' => $transition]]];
		}

		return (new FlowFiring(streamId: $stream, transition: $transition, froms: $froms, taken: $taken))
			->withPlaceItems(placeItems: $items)
			->withClaimedPlaces(claimedPlaces: array_merge($froms, $taken))
			->withLogEntry(logEntry: ['transition' => $transition, 'type' => 'x', 'status' => 'completed', 'itemsIn' => 1, 'itemsOut' => 1], enabledAfter: $enabledAfter);
	}

	/** The run as the database holds it, read through a THIRD fresh read on worker B's connection. */
	private function committed(): FlowRun {
		return (new FlowRunMapper($this->second))->findByUuid($this->runUuid);
	}

	/** Rows of a run table, counted on worker A's connection. */
	private function rowsOf(string $table): int {
		$qb = $this->first->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'n'))->from($table)->where($qb->expr()->eq('run_uuid', $qb->createNamedParameter($this->runUuid, IQueryBuilder::PARAM_STR)));
		return (int)$qb->executeQuery()->fetchOne();
	}

	public function testTheDecisionThreeInterleavingLeavesBothEffectsCommitted(): void {
		$this->seedRun(['a' => 1, 'b' => 1], ['sA' => ['0001.0001', 'a'], 'sB' => ['0001.0002', 'b']]);

		// t=1..10: both read {a:1, b:1}; A claims {a, c}, B claims {b, d}. Disjoint, so both are admitted.
		$this->assertSame(['a' => 1, 'b' => 1], $this->workerA->runs->findByUuid($this->runUuid)->getMarking());
		$this->assertSame(['a' => 1, 'b' => 1], $this->workerB->runs->findByUuid($this->runUuid)->getMarking());
		$this->assertSame(['a', 'c'], $this->workerA->claim($this->runUuid, 'sA', 'T1', ['a', 'c']));
		$this->assertSame(['b', 'd'], $this->workerB->claim($this->runUuid, 'sB', 'T2', ['b', 'd']));
		$this->assertSame(4, $this->rowsOf('openregister_flow_claims'));

		// t=13..18: B commits first, on its own connection.
		$this->workerB->commit($this->runUuid, $this->firing('sB', 'T2', ['b'], ['d']));
		$this->assertEqualsCanonicalizing(['a' => 1, 'd' => 1], $this->committed()->getMarking());

		// t=19..24: A commits from a locked RE-READ on its own connection, which already holds d.
		$this->workerA->commit($this->runUuid, $this->firing('sA', 'T1', ['a'], ['c']));

		$run = $this->committed();
		$this->assertEqualsCanonicalizing(['c' => 1, 'd' => 1], $run->getMarking(), 'both effects survive; nothing consumed comes back');
		$this->assertSame([['json' => ['via' => 'T1']]], $run->getPlaceItems()['c']);
		$this->assertSame([['json' => ['via' => 'T2']]], $run->getPlaceItems()['d']);
		$this->assertSame(2, (int)$run->getFirings());
		$this->assertSame(2, $this->rowsOf('openregister_flow_steps'));
		$this->assertSame(0, $this->rowsOf('openregister_flow_claims'), 'each commit released its own claims');
	}

	public function testTwoWorkersOnOneTransitionProduceExactlyOneFiring(): void {
		$this->seedRun(['a' => 1], ['sA' => ['0001', 'a']]);

		$wonA = $this->workerA->claim($this->runUuid, 'sA', 'T1', ['a', 'c']);
		$wonB = $this->workerB->claim($this->runUuid, 'sA', 'T1', ['a', 'c']);

		$this->assertSame(['a', 'c'], $wonA);
		$this->assertNull($wonB, 'the unique index admits one holder per place');
		$this->assertSame(2, $this->rowsOf('openregister_flow_claims'), 'the loser left no partial claim behind');

		// Only the winner dispatches and commits: one marking write, one step row.
		$this->workerA->commit($this->runUuid, $this->firing('sA', 'T1', ['a'], ['c']));
		$run = $this->committed();
		$this->assertSame(['c' => 1], $run->getMarking());
		$this->assertSame(1, (int)$run->getFirings());
		$this->assertSame(1, $this->rowsOf('openregister_flow_steps'));
	}

	public function testAContendedClaimIsSkippedAndTheFiringStaysEnabled(): void {
		$this->seedRun(['a' => 1, 'b' => 1], ['sA' => ['0001.0001', 'a'], 'sB' => ['0001.0002', 'b']]);

		// A holds `c`, which B's transition also produces: B is refused, never waits.
		$this->assertSame(['a', 'c'], $this->workerA->claim($this->runUuid, 'sA', 'T1', ['a', 'c']));
		$this->assertNull($this->workerB->claim($this->runUuid, 'sB', 'T3', ['b', 'c']));

		// Nothing of B's was written: `b` is still marked, so T3 is still enabled for the next pass.
		$this->assertSame(['a' => 1, 'b' => 1], $this->committed()->getMarking());
		$this->assertSame(0, $this->rowsOf('openregister_flow_steps'));

		// Once A committed and released, B's next pass gets the claim and fires.
		$this->workerA->commit($this->runUuid, $this->firing('sA', 'T1', ['a'], ['c']));
		$this->assertSame(['b', 'c'], $this->workerB->claim($this->runUuid, 'sB', 'T3', ['b', 'c']));
	}

	public function testAJoinWithSimultaneousArrivalsFiresOnceReadingBothBranches(): void {
		$this->seedRun(['x' => 1, 'y' => 1], ['sX' => ['0001.0001', 'x'], 'sY' => ['0001.0002', 'y']]);

		// Both branches arrive, each on its own connection; the second arrival enables the join.
		$this->assertNotNull($this->workerA->claim($this->runUuid, 'sX', 'ex', ['x', 'j#e1']));
		$this->assertNotNull($this->workerB->claim($this->runUuid, 'sY', 'ey', ['y', 'j#e2']));
		$this->workerA->commit($this->runUuid, $this->firing('sX', 'ex', ['x'], ['j#e1']));
		$this->workerB->commit($this->runUuid, $this->firing('sY', 'ey', ['y'], ['j#e2'], true));

		$afterArrivals = $this->committed();
		$this->assertEqualsCanonicalizing(['j#e1' => 1, 'j#e2' => 1], $afterArrivals->getMarking());
		$this->assertNotSame(FlowRun::STATUS_COMPLETED, $afterArrivals->getStatus(), 'an enabled join is never reported completed');

		// Both workers see the join enabled and race for it: its claim is its whole input set.
		$joinPlaces = ['j#e1', 'j#e2', 'after'];
		$wonA = $this->workerA->claim($this->runUuid, 'sX', 'j', $joinPlaces);
		$wonB = $this->workerB->claim($this->runUuid, 'sX', 'j', $joinPlaces);
		$this->assertCount(1, array_filter([$wonA, $wonB]), 'exactly one worker holds the join');

		$winner = $wonA !== null ? $this->workerA : $this->workerB;
		$items  = $this->committed()->getPlaceItems();
		$this->assertSame('ex', $items['j#e1'][0]['json']['via']);
		$this->assertSame('ey', $items['j#e2'][0]['json']['via'], 'the join reads both branches\' items from the committed row');

		$join = (new FlowFiring(streamId: 'sX', transition: 'j', froms: ['j#e1', 'j#e2'], taken: ['after']))
			->withPlaceItems(placeItems: ['after' => [['json' => ['via' => 'j']]]])
			->withClaimedPlaces(claimedPlaces: $joinPlaces)
			->withConsumedStreamIds(consumedStreamIds: ['sY'])
			->withLogEntry(logEntry: ['transition' => 'j', 'status' => 'completed'], enabledAfter: false);
		$winner->commit($this->runUuid, $join);

		$run = $this->committed();
		$this->assertSame(['after' => 1], $run->getMarking());
		$this->assertSame(3, (int)$run->getFirings(), 'two arrivals and ONE join');
		$this->assertSame(3, $this->rowsOf('openregister_flow_steps'));
	}

	public function testAJoinEnabledByTheLastCommitOfAPassIsLeftForTheNextPass(): void {
		$this->seedRun(['x' => 1, 'j#e1' => 1], ['sX' => ['0001.0001', 'j#e1'], 'sY' => ['0001.0002', 'x']]);

		// Worker B's pass ends with the last arrival; its loop is over and nobody re-evaluates in it.
		$this->assertNotNull($this->workerB->claim($this->runUuid, 'sY', 'ey', ['x', 'j#e2']));
		$this->workerB->commit($this->runUuid, $this->firing('sY', 'ey', ['x'], ['j#e2'], true));

		$between = $this->committed();
		$this->assertNotSame(FlowRun::STATUS_COMPLETED, $between->getStatus(), 'never reported completed with tokens on the join');
		$this->assertEqualsCanonicalizing(['j#e1' => 1, 'j#e2' => 1], $between->getMarking());

		// The next pass (worker A, its own connection) finds it enabled and fires it.
		$this->assertNotNull($this->workerA->claim($this->runUuid, 'sX', 'j', ['j#e1', 'j#e2', 'after']));
		$join = (new FlowFiring(streamId: 'sX', transition: 'j', froms: ['j#e1', 'j#e2'], taken: ['after']))
			->withPlaceItems(placeItems: ['after' => []])
			->withClaimedPlaces(claimedPlaces: ['j#e1', 'j#e2', 'after'])
			->withConsumedStreamIds(consumedStreamIds: ['sY'])
			->withLogEntry(logEntry: ['transition' => 'j', 'status' => 'completed'], enabledAfter: false);
		$this->workerA->commit($this->runUuid, $join);
		$this->assertSame(['after' => 1], $this->committed()->getMarking());
	}
}
