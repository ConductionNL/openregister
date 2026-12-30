<?php

/**
 * Arming and cancelling one plan-item deadline, without the facade in front.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Case
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-deadlines-run-on-the-shared-clock
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Case;

use DateTimeImmutable;
use OCA\OpenRegister\Db\CaseItem;
use OCA\OpenRegister\Db\FlowTimer;
use OCA\OpenRegister\Service\Case\CaseItemDeadline;
use OCA\OpenRegister\Service\Case\CaseItemTimerArming;
use OCA\OpenRegister\Service\Case\CaseTimerReporting;
use OCA\OpenRegister\Service\Case\UnarmedTimerMarkers;
use OCA\OpenRegister\Service\Flow\Timer\FlowTimerAct;
use OCA\OpenRegister\Service\Flow\Timer\FlowTimerService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * What the arming collaborator does with one item and one deadline.
 */
final class CaseItemTimerArmingTest extends TestCase {

	/**
	 * The one clock.
	 *
	 * @var FlowTimerService&MockObject
	 */
	private FlowTimerService $timers;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Fresh mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->timers = $this->createMock(originalClassName: FlowTimerService::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
	}//end setUp()

	/**
	 * The collaborator under test.
	 *
	 * @param UnarmedTimerMarkers|null $markers Where an unarmed statutory item is marked.
	 *
	 * @return CaseItemTimerArming The collaborator.
	 */
	private function arming(?UnarmedTimerMarkers $markers = null): CaseItemTimerArming {
		return new CaseItemTimerArming(timers: $this->timers, reporting: new CaseTimerReporting(logger: $this->logger, markers: $markers));
	}//end arming()

	/**
	 * An active item, statutory for its own key when asked.
	 *
	 * @param bool $statutory Whether its expiry is a statutory term.
	 *
	 * @return CaseItem The item.
	 */
	private static function item(bool $statutory): CaseItem {
		$item = CaseFixtures::row(id: 7, key: 'beoordeling', type: CaseItem::TYPE_HUMAN_TASK, state: CaseItem::STATE_ACTIVE);
		$item->setPlanSettings(['statutory' => ($statutory === true ? ['beoordeling'] : [])]);

		return $item;
	}//end item()

	/**
	 * A due date advises, a statutory expiry enforces, any other expiry is a service norm.
	 *
	 * @return void
	 */
	public function testLegalEffectFollowsThePurposeAndTheStatutoryList(): void {
		$statutory = self::item(statutory: true);
		$plain     = self::item(statutory: false);
		$arming    = $this->arming();

		$this->assertSame(expected: FlowTimer::LEGAL_NONE, actual: $arming->legalEffect(item: $statutory, purpose: FlowTimer::PURPOSE_DUE));
		$this->assertSame(expected: FlowTimer::LEGAL_WETTELIJK, actual: $arming->legalEffect(item: $statutory, purpose: FlowTimer::PURPOSE_EXPIRY));
		$this->assertSame(expected: FlowTimer::LEGAL_SERVICENORM, actual: $arming->legalEffect(item: $plain, purpose: FlowTimer::PURPOSE_EXPIRY));
	}//end testLegalEffectFollowsThePurposeAndTheStatutoryList()

	/**
	 * A deadline ahead is handed to the clock with the item's subject, purpose and a statutory term's expiry action.
	 *
	 * @return void
	 */
	public function testADeadlineAheadArmsOneTimerForTheItem(): void {
		$now   = new DateTimeImmutable('2026-10-01T10:00:00+00:00');
		$armed = [];
		$this->timers->expects($this->once())->method('arm')->willReturnCallback(
			function (array $config) use (&$armed): FlowTimer {
				$armed[] = $config;

				return new FlowTimer();
			}
		);

		$result = $this->arming()->arm(
			due: new CaseItemDeadline(item: self::item(statutory: true), purpose: FlowTimer::PURPOSE_EXPIRY, deadline: new DateTimeImmutable('2026-10-04T10:00:00+00:00')),
			act: new FlowTimerAct(actor: null, now: $now)
		);

		$this->assertTrue(condition: $result);
		$this->assertSame(expected: 'case-item', actual: $armed[0]['subjectType']);
		$this->assertSame(expected: 'item-7', actual: $armed[0]['subjectUuid']);
		$this->assertSame(expected: FlowTimer::PURPOSE_EXPIRY, actual: $armed[0]['purpose']);
		$this->assertSame(expected: CaseItemTimerArming::ON_EXPIRY, actual: $armed[0]['onExpiry']);
		$this->assertSame(expected: ['value' => 72, 'unit' => 'hours'], actual: $armed[0]['sla']);
	}//end testADeadlineAheadArmsOneTimerForTheItem()

	/**
	 * A deadline that already passed arms nothing and says so.
	 *
	 * @return void
	 */
	public function testADeadlineThatPassedArmsNothing(): void {
		$this->timers->expects($this->never())->method('arm');
		$this->logger->expects($this->once())->method('info')->with($this->stringContains(string: 'became active after its deadline'));

		$result = $this->arming()->arm(
			due: new CaseItemDeadline(item: self::item(statutory: false), purpose: FlowTimer::PURPOSE_DUE, deadline: new DateTimeImmutable('2026-09-01T10:00:00+00:00')),
			act: new FlowTimerAct(actor: null, now: new DateTimeImmutable('2026-10-01T10:00:00+00:00'))
		);

		$this->assertFalse(condition: $result);
	}//end testADeadlineThatPassedArmsNothing()

	/**
	 * A refused arm is reported and answers false; it is never thrown.
	 *
	 * @return void
	 */
	public function testARefusedArmIsReportedNotThrown(): void {
		$this->timers->method('arm')->willThrowException(new RuntimeException('clock down'));
		$this->logger->expects($this->atLeastOnce())->method('error');

		$result = $this->arming()->arm(
			due: new CaseItemDeadline(item: self::item(statutory: true), purpose: FlowTimer::PURPOSE_EXPIRY, deadline: new DateTimeImmutable('2026-10-04T10:00:00+00:00')),
			act: new FlowTimerAct(actor: null, now: new DateTimeImmutable('2026-10-01T10:00:00+00:00'))
		);

		$this->assertFalse(condition: $result);
	}//end testARefusedArmIsReportedNotThrown()

	/**
	 * A terminal item has its subject's timers cancelled; a failing cancel is logged and answers 0.
	 *
	 * @return void
	 */
	public function testCancelAnswersTheCountAndSwallowsAFailure(): void {
		$item = CaseFixtures::row(id: 5, key: 'beoordeling', type: CaseItem::TYPE_HUMAN_TASK, state: CaseItem::STATE_COMPLETED);
		$this->timers->expects($this->exactly(count: 2))->method('cancelForSubject')->willReturnOnConsecutiveCalls(
			2,
			$this->throwException(exception: new RuntimeException('db down'))
		);
		$this->logger->expects($this->once())->method('warning')->with($this->stringContains(string: 'Could not cancel'));

		$this->assertSame(expected: 2, actual: $this->arming()->cancel(item: $item));
		$this->assertSame(expected: 0, actual: $this->arming()->cancel(item: $item));
	}//end testCancelAnswersTheCountAndSwallowsAFailure()

	/**
	 * Marking without a marker store is quiet.
	 *
	 * @return void
	 */
	public function testMarkWithoutAStoreIsQuiet(): void {
		$this->logger->expects($this->never())->method('error');

		$this->arming()->mark(item: self::item(statutory: true));
	}//end testMarkWithoutAStoreIsQuiet()
}//end class
