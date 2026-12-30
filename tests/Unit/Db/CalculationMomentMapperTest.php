<?php

/**
 * CalculationMomentMapper's reads and writes, run on a migrated in-memory SQLite table.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Db\CalculationMoment;
use OCA\OpenRegister\Db\CalculationMomentMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use OCP\AppFramework\Db\Entity;
use OCP\DB\Exception as DbException;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CalculationMomentMapper::class)]
#[CoversClass(CalculationMoment::class)]
final class CalculationMomentMapperTest extends TestCase {

	private MigratedSqliteDatabase $database;

	private CalculationMomentMapper $mapper;

	protected function setUp(): void {
		$this->database = new MigratedSqliteDatabase(test: $this, tables: [CalculationMomentMapper::TABLE]);
		$this->mapper   = new CalculationMomentMapper($this->database->idbConnection());
	}//end setUp()

	private function object(string $uuid): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setRegister('7');
		$object->setSchema('12');
		return $object;
	}//end object()

	public function testArmingStoresTheMomentInUtc(): void {
		$moment = $this->mapper->arm((new CalculationMoment())->about($this->object('case-1'), 'calc:isOverdue')->at(new DateTimeImmutable('2027-01-05T18:00:00+01:00')));

		$this->assertTrue($moment->isCalculation());
		$this->assertSame('isOverdue', $moment->subjectName());
		$this->assertSame(7, $moment->getRegisterId());
		$this->assertSame(12, $moment->getSchemaId());

		$due = $this->mapper->findDue(new DateTimeImmutable('2027-01-05T17:00:00+00:00'), 10);
		$this->assertCount(1, $due);
		$this->assertSame('case-1', $due[0]->getObjectUuid());
		$this->assertSame([], $this->mapper->findDue(new DateTimeImmutable('2027-01-05T16:59:59+00:00'), 10));
	}//end testArmingStoresTheMomentInUtc()

	public function testReArmingReplacesTheEarlierMoment(): void {
		$now = new DateTimeImmutable('2027-01-01T00:00:00+00:00');
		$this->mapper->arm((new CalculationMoment())->about($this->object('case-1'), 'rule:due-soon')->at(new DateTimeImmutable('2027-01-02T00:00:00+00:00')));
		$this->mapper->arm((new CalculationMoment())->about($this->object('case-1'), 'rule:due-soon')->at(new DateTimeImmutable('2027-02-02T00:00:00+00:00')));

		$due = $this->mapper->findDue(new DateTimeImmutable('2028-01-01T00:00:00+00:00'), 10);
		$this->assertCount(1, $due);
		$this->assertSame('2027-02-02', $due[0]->getDueAt()->format('Y-m-d'));
		$this->assertFalse($due[0]->isCalculation());
		$this->assertSame('due-soon', $due[0]->subjectName());
	}//end testReArmingReplacesTheEarlierMoment()

	/**
	 * A mapper whose first insert loses to a concurrent arm of the same subject, then fails with this reason.
	 *
	 * @param int $reason The `OCP\DB\Exception` reason the lost insert reports.
	 *
	 * @return CalculationMomentMapper The mapper.
	 */
	private function mapperLosingTheFirstInsert(int $reason): CalculationMomentMapper {
		$violation = $this->createMock(DbException::class);
		$violation->method('getReason')->willReturn($reason);
		$competing = (new CalculationMoment())->about($this->object('case-1'), 'calc:isOverdue')->at(new DateTimeImmutable('2027-01-02T00:00:00+00:00'));

		return new class($this->database->idbConnection(), $competing, $violation) extends CalculationMomentMapper {

			/**
			 * Whether the first insert has been lost.
			 *
			 * @var boolean
			 */
			private bool $lost = false;

			public function __construct(IDBConnection $db, private readonly CalculationMoment $competing, private readonly DbException $violation) {
				parent::__construct($db);
			}

			public function insert(Entity $entity): Entity {
				if ($this->lost === false) {
					$this->lost = true;
					$this->competing->setArmedAt(new DateTime('now', new DateTimeZone('UTC')));
					parent::insert($this->competing);

					throw $this->violation;
				}

				return parent::insert($entity);
			}
		};
	}//end mapperLosingTheFirstInsert()

	public function testArmingBesideAConcurrentArmReplacesItInsteadOfFailing(): void {
		$mapper = $this->mapperLosingTheFirstInsert(DbException::REASON_UNIQUE_CONSTRAINT_VIOLATION);

		$mapper->arm((new CalculationMoment())->about($this->object('case-1'), 'calc:isOverdue')->at(new DateTimeImmutable('2027-02-02T00:00:00+00:00')));

		$due = $this->mapper->findDue(new DateTimeImmutable('2028-01-01T00:00:00+00:00'), 10);
		$this->assertCount(1, $due);
		$this->assertSame('2027-02-02', $due[0]->getDueAt()->format('Y-m-d'));
	}//end testArmingBesideAConcurrentArmReplacesItInsteadOfFailing()

	public function testAnyOtherDatabaseFailureWhileArmingPropagates(): void {
		$mapper = $this->mapperLosingTheFirstInsert(DbException::REASON_CONNECTION_LOST);

		$this->expectException(DbException::class);
		$mapper->arm((new CalculationMoment())->about($this->object('case-1'), 'calc:isOverdue')->at(new DateTimeImmutable('2027-02-02T00:00:00+00:00')));
	}//end testAnyOtherDatabaseFailureWhileArmingPropagates()

	public function testDueMomentsComeEarliestFirstWithinTheLimit(): void {
		$now = new DateTimeImmutable('2027-01-01T00:00:00+00:00');
		$this->mapper->arm((new CalculationMoment())->about($this->object('case-2'), 'calc:a')->at(new DateTimeImmutable('2027-01-03T00:00:00+00:00')));
		$this->mapper->arm((new CalculationMoment())->about($this->object('case-1'), 'calc:a')->at(new DateTimeImmutable('2027-01-02T00:00:00+00:00')));
		$this->mapper->arm((new CalculationMoment())->about($this->object('case-3'), 'calc:a')->at(new DateTimeImmutable('2027-01-04T00:00:00+00:00')));

		$due = $this->mapper->findDue(new DateTimeImmutable('2027-01-05T00:00:00+00:00'), 2);
		$this->assertSame(['case-1', 'case-2'], array_map(static fn (CalculationMoment $m): string => $m->getObjectUuid(), $due));
	}//end testDueMomentsComeEarliestFirstWithinTheLimit()

	public function testAMomentIsClaimedOnce(): void {
		$now = new DateTimeImmutable('2027-01-01T00:00:00+00:00');
		$this->mapper->arm((new CalculationMoment())->about($this->object('case-1'), 'calc:isOverdue')->at($now));
		$due = $this->mapper->findDue($now, 10);

		$this->assertTrue($this->mapper->claim($due[0]));
		$this->assertFalse($this->mapper->claim($due[0]));
		$this->assertSame([], $this->mapper->findDue($now, 10));
	}//end testAMomentIsClaimedOnce()

	public function testAMomentReArmedAfterItWasReadIsNotClaimed(): void {
		$now = new DateTimeImmutable('2027-01-01T00:00:00+00:00');
		$this->mapper->arm((new CalculationMoment())->about($this->object('case-1'), 'calc:isOverdue')->at($now));
		$read = $this->mapper->findDue($now, 10)[0];
		$this->mapper->arm((new CalculationMoment())->about($this->object('case-1'), 'calc:isOverdue')->at($now->modify('+1 day')));

		$this->assertFalse($this->mapper->claim($read));
		$this->assertCount(1, $this->mapper->findDue($now->modify('+2 days'), 10));
	}//end testAMomentReArmedAfterItWasReadIsNotClaimed()

	public function testAFailedMomentIsArmedAgainAtTheRetryTime(): void {
		$now = new DateTimeImmutable('2027-01-01T00:00:00+00:00');
		$this->mapper->arm((new CalculationMoment())->about($this->object('case-1'), 'calc:isOverdue')->at($now));
		$claimed = $this->mapper->findDue($now, 10)[0];
		$this->mapper->claim($claimed);

		$this->mapper->retry($claimed, $now->modify('+1 hour'));

		$this->assertSame([], $this->mapper->findDue($now, 10));
		$again = $this->mapper->findDue($now->modify('+1 hour'), 10);
		$this->assertCount(1, $again);
		$this->assertSame('calc:isOverdue', $again[0]->getSubject());
		$this->assertSame(12, $again[0]->getSchemaId());
	}//end testAFailedMomentIsArmedAgainAtTheRetryTime()

	public function testAClosedObjectLosesEveryMoment(): void {
		$now = new DateTimeImmutable('2027-01-01T00:00:00+00:00');
		$this->mapper->arm((new CalculationMoment())->about($this->object('case-1'), 'calc:isOverdue')->at($now));
		$this->mapper->arm((new CalculationMoment())->about($this->object('case-1'), 'rule:due-soon')->at($now));
		$this->mapper->arm((new CalculationMoment())->about($this->object('case-2'), 'calc:isOverdue')->at($now));

		$this->assertSame(2, $this->mapper->deleteForObject('case-1'));
		$this->assertSame(1, $this->mapper->disarm('case-2', 'calc:isOverdue'));
		$this->assertSame([], $this->mapper->findDue($now, 10));
	}//end testAClosedObjectLosesEveryMoment()
}//end class
