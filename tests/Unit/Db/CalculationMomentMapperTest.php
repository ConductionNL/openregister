<?php

/**
 * Calculation moments on the FlowTimer table: armed as `moment` rows without
 * a calendar or legal effect, replaced per subject, claimed once, retried.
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

namespace OCA\OpenRegister\Tests\Unit\Db;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions and mock expectations.

use DateTime;
use DateTimeImmutable;
use OCA\OpenRegister\Db\CalculationMoment;
use OCA\OpenRegister\Db\CalculationMomentMapper;
use OCA\OpenRegister\Db\FlowTimer;
use OCA\OpenRegister\Db\FlowTimerMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * A moment is a FlowTimer row with purpose `moment`, written through the mapper only.
 *
 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
 */
#[CoversClass(CalculationMomentMapper::class)]
#[CoversClass(CalculationMoment::class)]
#[UsesClass(FlowTimer::class)]
#[UsesClass(ObjectEntity::class)]
final class CalculationMomentMapperTest extends TestCase {

	/**
	 * The timer table.
	 *
	 * @var FlowTimerMapperInterface&MockObject
	 */
	private FlowTimerMapperInterface&MockObject $timers;

	/**
	 * Set up a timer table that returns what it is given.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->timers = $this->createMock(FlowTimerMapperInterface::class);
		$this->timers->method('insert')->willReturnArgument(0);
	}//end setUp()

	/**
	 * A moment for `calc:isOverdue` of case-1 in register 3, schema 7, due at the given instant.
	 *
	 * @param string $at The instant.
	 *
	 * @return CalculationMoment The moment.
	 */
	private static function moment(string $at): CalculationMoment {
		$object = new ObjectEntity();
		$object->setUuid('case-1');
		$object->setRegister('3');
		$object->setSchema('7');

		return (new CalculationMoment())->about($object, CalculationMoment::CALCULATION . 'isOverdue')->at(new DateTimeImmutable($at));
	}//end moment()

	public function testArmingWritesAMomentRowWithoutCalendarOrLegalEffect(): void {
		$inserted = null;
		$this->timers = $this->createMock(FlowTimerMapperInterface::class);
		$this->timers->expects($this->once())->method('deleteMoments')->with('case-1', 'calc:isOverdue');
		$this->timers->method('insert')->willReturnCallback(static function (FlowTimer $timer) use (&$inserted): FlowTimer {
			$inserted = $timer;
			return $timer;
		});

		$stored = (new CalculationMomentMapper($this->timers))->arm(self::moment('2027-01-03T18:00:00+01:00'));

		self::assertInstanceOf(FlowTimer::class, $inserted);
		self::assertSame(FlowTimer::PURPOSE_MOMENT, $inserted->getPurpose());
		self::assertSame(FlowTimer::LEGAL_NONE, $inserted->getLegalEffect());
		self::assertSame(FlowTimer::STATE_ARMED, $inserted->getState());
		self::assertNull($inserted->getCalendarSlug());
		self::assertNull($inserted->getLadderSlug());
		self::assertSame(['object', 'case-1', 'calc:isOverdue'], [$inserted->getSubjectType(), $inserted->getSubjectUuid(), $inserted->getNodeId()]);
		self::assertSame(['registerId' => 3, 'schemaId' => 7], $inserted->getMetadata());
		self::assertSame('2027-01-03T17:00:00+00:00', $inserted->getFireAt()->format(DATE_ATOM), 'the instant is kept in UTC');
		self::assertNotSame('', (string) $stored->getId());
		self::assertSame(7, $stored->getSchemaId());
	}//end testArmingWritesAMomentRowWithoutCalendarOrLegalEffect()

	public function testDueMomentsAreReadFromTheMomentScan(): void {
		$timer = self::moment('2027-01-03T17:00:00Z')->toTimer('t-1', new DateTime('2027-01-02T10:00:00Z'));
		$this->timers->expects($this->once())->method('findDueMoments')->with($this->anything(), 50)->willReturn([$timer]);

		$due = (new CalculationMomentMapper($this->timers))->findDue(new DateTimeImmutable('2027-01-03T17:05:00Z'), 50);

		self::assertCount(1, $due);
		self::assertSame('t-1', $due[0]->getId());
		self::assertSame('calc:isOverdue', $due[0]->getSubject());
		self::assertSame('isOverdue', $due[0]->subjectName());
		self::assertTrue($due[0]->isCalculation());
		self::assertSame(3, $due[0]->getRegisterId());
	}//end testDueMomentsAreReadFromTheMomentScan()

	public function testAMomentIsClaimedOnceAndThenDeleted(): void {
		$moment = self::moment('2027-01-03T17:00:00Z');
		$moment->setId('t-1');
		$this->timers->expects($this->exactly(2))->method('claimFired')->with('t-1', $this->anything())->willReturnOnConsecutiveCalls(true, false);
		$this->timers->expects($this->once())->method('deleteMoments')->with('case-1', 'calc:isOverdue');

		$mapper = new CalculationMomentMapper($this->timers);
		self::assertTrue($mapper->claim($moment));
		self::assertFalse($mapper->claim($moment), 'a second runner loses the claim');
	}//end testAMomentIsClaimedOnceAndThenDeleted()

	public function testAMomentNeverStoredIsNotClaimed(): void {
		$this->timers->expects($this->never())->method('claimFired');

		self::assertFalse((new CalculationMomentMapper($this->timers))->claim(self::moment('2027-01-03T17:00:00Z')));
	}//end testAMomentNeverStoredIsNotClaimed()

	public function testAFailedMomentIsArmedAgainAtTheRetryTime(): void {
		$moment = self::moment('2027-01-03T17:00:00Z');
		$moment->setId('t-1');

		$again = (new CalculationMomentMapper($this->timers))->retry($moment, new DateTimeImmutable('2027-01-03T18:00:00Z'));

		self::assertSame('calc:isOverdue', $again->getSubject());
		self::assertSame('2027-01-03T18:00:00+00:00', $again->getDueAt()->format(DATE_ATOM));
		self::assertNotSame('t-1', $again->getId());
	}//end testAFailedMomentIsArmedAgainAtTheRetryTime()

	public function testAClosedObjectLosesEveryMoment(): void {
		$this->timers->expects($this->once())->method('deleteMoments')->with('case-1', null)->willReturn(2);

		self::assertSame(2, (new CalculationMomentMapper($this->timers))->deleteForObject('case-1'));
	}//end testAClosedObjectLosesEveryMoment()
}//end class
