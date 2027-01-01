<?php

/**
 * The delegation grant mapper against the table the app's migrations create.
 *
 * The delegation services mock this mapper, so its queries only ran on mocked
 * query builders. These tests run them as SQL on the migrated
 * `openregister_delegation_grants` table: the grants between two users and
 * those held by or over one user newest first, the requests still awaiting an
 * answer, and the outstanding request whose scope matches (key order does not
 * matter; only the newest open request is compared).
 *
 * It needs a Nextcloud server's classes for the migrated table, like the other
 * MigratedSqliteDatabase tests, so it runs in CI and not in a bare clone.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\DelegationGrant;
use OCA\OpenRegister\Db\DelegationGrantMapper;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\DelegationGrantMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\DelegationGrant::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class DelegationGrantMapperMigratedTest extends TestCase {

	private DelegationGrantMapper $mapper;

	protected function setUp(): void {
		$database     = new MigratedSqliteDatabase($this, ['openregister_delegation_grants']);
		$this->mapper = new DelegationGrantMapper(db: $database->idbConnection());

		// [uuid, principal, actingAs, status, scope], stored in this (id) order.
		$rows = [
			['g-1', 'ines', 'karel', DelegationGrant::STATUS_GRANTED, ['register' => 'r1']],
			['g-2', 'ines', 'karel', DelegationGrant::STATUS_REQUESTED, ['register' => 'r1', 'schemas' => ['b' => 2, 'a' => 1]]],
			['g-3', 'piet', 'karel', DelegationGrant::STATUS_PENDING, ['register' => 'r2']],
			['g-4', 'ines', 'piet', DelegationGrant::STATUS_REQUESTED, ['register' => 'r1']],
			['g-5', 'ines', 'karel', DelegationGrant::STATUS_DENIED, ['register' => 'r3']],
			['g-6', 'ines', 'piet', DelegationGrant::STATUS_GRANTED, ['register' => 'r9']],
			['g-7', 'ines', 'piet', DelegationGrant::STATUS_PENDING, ['register' => 'r5']],
			['g-8', 'piet', 'karel', DelegationGrant::STATUS_GRANTED, ['register' => 'r8']],
		];
		foreach ($rows as [$uuid, $principal, $actingAs, $status, $scope]) {
			$grant = new DelegationGrant();
			$grant->setUuid($uuid);
			$grant->setPrincipal($principal);
			$grant->setActingAs($actingAs);
			$grant->setStatus($status);
			$grant->setScope($scope);
			$this->mapper->insert($grant);
		}
	}//end setUp()

	/**
	 * The uuids of the given grants, in the order they came back.
	 *
	 * @param DelegationGrant[] $grants The grants.
	 *
	 * @return string[]
	 */
	private static function uuids(array $grants): array {
		return array_map(static fn (DelegationGrant $grant): string => (string) $grant->getUuid(), $grants);
	}//end uuids()

	/**
	 * Grants between two users, held by one and over one, newest first; one by uuid.
	 *
	 * @return void
	 */
	public function testListingsNewestFirst(): void {
		$this->assertSame(['g-5', 'g-2', 'g-1'], self::uuids($this->mapper->findFor(principal: 'ines', actingAs: 'karel')));
		$this->assertSame(['g-7', 'g-6', 'g-5', 'g-4', 'g-2', 'g-1'], self::uuids($this->mapper->findHeldBy(principal: 'ines')));
		$this->assertSame(['g-8', 'g-5', 'g-3', 'g-2', 'g-1'], self::uuids($this->mapper->findGrantsOver(actingAs: 'karel')));
		$this->assertSame('piet', $this->mapper->findByUuid(uuid: 'g-3')->getPrincipal());

		$this->expectException(DoesNotExistException::class);
		$this->mapper->findByUuid(uuid: 'g-none');
	}//end testListingsNewestFirst()

	/**
	 * Requests awaiting an answer: requested or pending only, newest first.
	 *
	 * @return void
	 */
	public function testAwaitingAnswer(): void {
		$this->assertSame(['g-3', 'g-2'], self::uuids($this->mapper->findAwaitingAnswerBy(actingAs: 'karel')));
		$this->assertSame(['g-7', 'g-4'], self::uuids($this->mapper->findAwaitingAnswerBy(actingAs: 'piet')));
		$this->assertSame([], $this->mapper->findAwaitingAnswerBy(actingAs: 'ines'));
	}//end testAwaitingAnswer()

	/**
	 * The outstanding request with the same scope, whatever its key order; another scope finds none.
	 *
	 * @return void
	 */
	public function testFindOutstandingRequestMatchesScope(): void {
		$wanted = new DelegationGrant();
		$wanted->setPrincipal('ines');
		$wanted->setActingAs('karel');
		$wanted->setScope(['schemas' => ['a' => 1, 'b' => 2], 'register' => 'r1']);

		$this->assertSame('g-2', $this->mapper->findOutstandingRequest(wanted: $wanted)?->getUuid());

		// Only open requests count: the granted g-1 has this scope but is not outstanding.
		$wanted->setScope(['register' => 'r1']);
		$this->assertNull($this->mapper->findOutstandingRequest(wanted: $wanted));

		// The newest open request is the one compared (a granted grant is not open):
		// g-7 hides the older g-4 with another scope.
		$wanted->setActingAs('piet');
		$this->assertNull($this->mapper->findOutstandingRequest(wanted: $wanted));
		$wanted->setScope(['register' => 'r5']);
		$this->assertSame('g-7', $this->mapper->findOutstandingRequest(wanted: $wanted)?->getUuid());

		// A newer granted grant between the same users does not hide the open request.
		$wanted->setPrincipal('piet');
		$wanted->setActingAs('karel');
		$wanted->setScope(['register' => 'r2']);
		$this->assertSame('g-3', $this->mapper->findOutstandingRequest(wanted: $wanted)?->getUuid());

		$wanted->setPrincipal('karel');
		$this->assertNull($this->mapper->findOutstandingRequest(wanted: $wanted));
	}//end testFindOutstandingRequestMatchesScope()
}//end class
