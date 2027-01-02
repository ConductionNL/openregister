<?php

/**
 * Calculation moments on the timer table: the moment reads select only
 * moment rows, and the legal timer reads on a subject or a state leave them out.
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

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions and the query harness.

use DateTime;
use OCA\OpenRegister\Db\FlowTimer;
use OCA\OpenRegister\Db\FlowTimerMapper;
use OCA\OpenRegister\Db\FlowTimer\FlowTimerMomentsInterface;
use OCA\OpenRegister\Db\FlowTimer\TimerSubject;
use OCA\OpenRegister\Db\IdCursor;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A moment is a timer row with purpose `moment`, kept out of the legal timer reads.
 *
 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Db\FlowTimerMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowTimer::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowTimer\TimerSubject::class)]
#[UsesClass(\OCA\OpenRegister\Db\IdCursor::class)]
final class FlowTimerMapperMomentsTest extends TestCase {
	use FluentQueryBuilderTrait;

	/**
	 * A stored moment row as the database returns it.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function momentRow(): array {
		return [
			'id'           => 21,
			'uuid'         => 'moment-21',
			'subject_type' => 'object',
			'subject_uuid' => 'case-1',
			'node_id'      => 'calc:isOverdue',
			'app_id'       => 'openregister',
			'purpose'      => FlowTimer::PURPOSE_MOMENT,
			'legal_effect' => FlowTimer::LEGAL_NONE,
			'state'        => FlowTimer::STATE_ARMED,
			'anchor_at'    => '2027-01-02 10:00:00',
			'fire_at'      => '2027-01-03 17:00:00',
			'created'      => '2027-01-02 10:00:00',
		];
	}//end momentRow()

	/**
	 * The moment purpose is not one a flow can arm.
	 *
	 * @return void
	 */
	public function testAMomentIsNotAFlowPurpose(): void {
		self::assertSame('moment', FlowTimer::PURPOSE_MOMENT);
		self::assertNotContains(FlowTimer::PURPOSE_MOMENT, FlowTimer::PURPOSES);
	}//end testAMomentIsNotAFlowPurpose()

	/**
	 * The mapper offers the moment reads through its port.
	 *
	 * @return void
	 */
	public function testTheMapperImplementsTheMomentReads(): void {
		self::assertContains(FlowTimerMomentsInterface::class, class_implements(FlowTimerMapper::class));
	}//end testTheMapperImplementsTheMomentReads()

	/**
	 * The due scan reads armed moment rows whose instant has passed, oldest first, bounded.
	 *
	 * @return void
	 */
	public function testTheDueScanBoundsOnStatePurposeAndInstant(): void {
		$mapper = new FlowTimerMapper(db: $this->connectionWith(rows: [$this->momentRow()]));
		$due    = $mapper->findDueMoments(now: new DateTime('2027-01-03 17:05:00'), limit: 200);

		self::assertCount(1, $due);
		self::assertSame('calc:isOverdue', $due[0]->getNodeId());
		self::assertSame(FlowTimer::PURPOSE_MOMENT, $due[0]->getPurpose());
		self::assertTrue($this->saw('expr.eq', 'state'));
		self::assertTrue($this->saw('expr.eq', 'purpose'));
		self::assertTrue($this->saw('expr.isNotNull', 'fire_at'));
		self::assertTrue($this->saw('expr.lte', 'fire_at'));
		self::assertTrue($this->saw('orderBy', 'fire_at'));
		self::assertTrue($this->saw('setMaxResults', 200));
	}//end testTheDueScanBoundsOnStatePurposeAndInstant()

	/**
	 * An object's moments are read by purpose and by the object as subject, in any state.
	 *
	 * @return void
	 */
	public function testAnObjectsMomentsAreReadByPurposeAndSubject(): void {
		$mapper  = new FlowTimerMapper(db: $this->connectionWith(rows: [$this->momentRow()]));
		$moments = $mapper->findMomentsOf(objectUuid: 'case-1');

		self::assertCount(1, $moments);
		self::assertSame('case-1', $moments[0]->getSubjectUuid());
		self::assertTrue($this->saw('expr.eq', 'purpose'));
		self::assertTrue($this->saw('expr.eq', 'subject_type'));
		self::assertTrue($this->saw('expr.eq', 'subject_uuid'));
		self::assertFalse($this->saw('expr.eq', 'state'), 'moments of any state are returned');
	}//end testAnObjectsMomentsAreReadByPurposeAndSubject()

	/**
	 * Deleting moments is guarded by the moment purpose, and narrows to one subject when asked.
	 *
	 * @return void
	 */
	public function testDeletingMomentsNeverReachesALegalTimer(): void {
		$mapper = new FlowTimerMapper(db: $this->connectionWith(affectedRows: 2));
		self::assertSame(2, $mapper->deleteMoments(objectUuid: 'case-1'));
		self::assertTrue($this->saw('delete'));
		self::assertTrue($this->saw('expr.eq', 'purpose'));
		self::assertTrue($this->saw('expr.eq', 'subject_uuid'));
		self::assertFalse($this->saw('expr.eq', 'node_id'), 'all of the object\'s moments without a subject');

		$mapper = new FlowTimerMapper(db: $this->connectionWith(affectedRows: 1));
		self::assertSame(1, $mapper->deleteMoments(objectUuid: 'case-1', subject: 'calc:isOverdue'));
		self::assertTrue($this->saw('expr.eq', 'purpose'));
		self::assertTrue($this->saw('expr.eq', 'node_id'));
	}//end testDeletingMomentsNeverReachesALegalTimer()

	/**
	 * The subject read the cancel and recalendar paths use leaves moments out, keeping rows without a purpose.
	 *
	 * @return void
	 */
	public function testTheSubjectReadLeavesMomentsOut(): void {
		$mapper = new FlowTimerMapper(db: $this->connectionWith(rows: []));
		$mapper->findBySubject(subject: new TimerSubject(type: 'object', uuid: 'case-1'));

		self::assertTrue($this->saw('expr.neq', 'purpose'));
		self::assertTrue($this->saw('expr.isNull', 'purpose'));
	}//end testTheSubjectReadLeavesMomentsOut()

	/**
	 * The paged state read of the invariant check leaves moments out.
	 *
	 * @return void
	 */
	public function testThePagedStateReadLeavesMomentsOut(): void {
		$mapper = new FlowTimerMapper(db: $this->connectionWith(rows: []));
		$mapper->findByStatePaged(state: FlowTimer::STATE_ARMED, cursor: new IdCursor(afterId: 0, limit: 100));

		self::assertTrue($this->saw('expr.neq', 'purpose'));
		self::assertTrue($this->saw('expr.isNull', 'purpose'));
	}//end testThePagedStateReadLeavesMomentsOut()
}//end class
