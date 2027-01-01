<?php

/**
 * The flow claim mapper against the table the app's migrations create.
 *
 * The flow engine's tests use an in-memory claim store, so these queries only
 * ran on mocked query builders. These tests run them as SQL on the migrated
 * `openregister_flow_claims` table: claiming a place, a run's claims in place
 * order, the held counts per run and per owner, releasing named places or an
 * owner's places, and the claims older than a moment, oldest first.
 *
 * It needs a Nextcloud server's classes for the migrated table, like the other
 * MigratedSqliteDatabase tests, so it runs in CI and not in a bare clone.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use OCA\OpenRegister\Db\FlowClaim;
use OCA\OpenRegister\Db\FlowClaimMapper;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\FlowClaimMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowClaim::class)]
#[UsesClass(\OCA\OpenRegister\Db\LinkColumn::class)]
#[UsesTrait(\OCA\OpenRegister\Db\SelectByColumnTrait::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class FlowClaimMapperMigratedTest extends TestCase {

	private FlowClaimMapper $mapper;

	protected function setUp(): void {
		$database     = new MigratedSqliteDatabase($this, ['openregister_flow_claims']);
		$this->mapper = new FlowClaimMapper(db: $database->idbConnection());

		// [run, place, owner, claimedAt].
		$rows = [
			['run-1', 'p-c', 'stream-1', '2026-12-07 09:03:00'],
			['run-1', 'p-a', 'stream-1', '2026-12-07 09:01:00'],
			['run-1', 'p-b', 'stream-2', '2026-12-07 09:02:00'],
			['run-2', 'p-a', 'stream-1', '2026-12-07 09:00:00'],
		];
		foreach ($rows as [$run, $place, $owner, $claimedAt]) {
			$claim = new FlowClaim();
			$claim->setRunUuid($run);
			$claim->setPlace($place);
			$claim->setOwner($owner);
			$claim->setClaimedAt(new DateTime($claimedAt));
			$this->assertTrue($this->mapper->insertOrRefuse(claim: $claim));
		}
	}//end setUp()

	/**
	 * The places of the given claims, prefixed by run, in the order they came back.
	 *
	 * @param FlowClaim[] $claims The claims.
	 *
	 * @return string[]
	 */
	private static function places(array $claims): array {
		return array_map(static fn (FlowClaim $claim): string => $claim->getRunUuid() . '/' . $claim->getPlace(), $claims);
	}//end places()

	/**
	 * A run's claims in place order; held counts per run and per owner.
	 *
	 * @return void
	 */
	public function testReadersAndCounts(): void {
		$this->assertSame(['run-1/p-a', 'run-1/p-b', 'run-1/p-c'], self::places($this->mapper->findByRun(runUuid: 'run-1')));
		$this->assertSame(3, $this->mapper->countHeldForRun(runUuid: 'run-1'));
		$this->assertSame(0, $this->mapper->countHeldForRun(runUuid: 'run-none'));
		$this->assertSame(3, $this->mapper->countHeldByOwner(owner: 'stream-1'));
		$this->assertSame(1, $this->mapper->countHeldByOwner(owner: 'stream-2'));
	}//end testReadersAndCounts()

	/**
	 * Releasing named places of one run, or an owner's places in one run.
	 *
	 * @return void
	 */
	public function testRelease(): void {
		$this->assertSame(0, $this->mapper->release(runUuid: 'run-1', places: []));
		$this->assertSame(2, $this->mapper->release(runUuid: 'run-1', places: ['x' => 'p-a', 'y' => 'p-c']));
		$this->assertSame(['run-1/p-b'], self::places($this->mapper->findByRun(runUuid: 'run-1')));
		$this->assertSame(['run-2/p-a'], self::places($this->mapper->findByRun(runUuid: 'run-2')));

		$this->assertSame(0, $this->mapper->releaseByOwner(runUuid: 'run-1', owner: 'stream-1'));
		$this->assertSame(1, $this->mapper->releaseByOwner(runUuid: 'run-1', owner: 'stream-2'));
		$this->assertSame(1, $this->mapper->countHeldByOwner(owner: 'stream-1'));
	}//end testRelease()

	/**
	 * The claims older than a moment (strictly), oldest first, capped.
	 *
	 * @return void
	 */
	public function testFindOlderThan(): void {
		$before = new DateTime('2026-12-07 09:02:00');

		$this->assertSame(['run-2/p-a', 'run-1/p-a'], self::places($this->mapper->findOlderThan(before: $before)));
		$this->assertSame(['run-2/p-a'], self::places($this->mapper->findOlderThan(before: $before, limit: 1)));
	}//end testFindOlderThan()
}//end class
