<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use DateTime;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Service\Flow\FlowCalendarDue;
use OCA\OpenRegister\Service\Flow\FlowCalendarPlacement;
use OCA\OpenRegister\Service\Flow\Nodes\TriggerCalendarMoment;
use OCA\OpenRegister\Service\Flow\Timer\SlaCalculator;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A calendar placement reads the date value its trigger names, and FlowCalendarDue counts when it comes due.
 *
 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#1-calendar-trigger
 */
class FlowCalendarPlacementTest extends TestCase {

	/**
	 * A placement for a record with the given data.
	 *
	 * @param array<string, mixed> $config The trigger's config.
	 * @param array<string, mixed> $data   The record's data.
	 *
	 * @return FlowCalendarPlacement
	 */
	private static function placement(array $config, array $data): FlowCalendarPlacement {
		$flow = new Flow();
		$flow->setUuid('flow-1');
		$flow->setOrganisation('org-1');

		return new FlowCalendarPlacement(flow: $flow, node: ['id' => 'reminder', 'config' => $config], objectUuid: 'o-1', data: $data);
	}//end placement()

	/**
	 * The date value is the trimmed string under the trigger's date property, and empty otherwise.
	 *
	 * @return void
	 */
	public function testTheDateValueIsTheTrimmedStringTheTriggerNames(): void {
		$this->assertSame('2027-03-31', self::placement(['dateProperty' => 'end'], ['end' => ' 2027-03-31 '])->dateValue());
		$this->assertSame('', self::placement(['dateProperty' => 'end'], ['end' => 20270331])->dateValue());
		$this->assertSame('', self::placement(['dateProperty' => 'end'], [])->dateValue());
		$this->assertSame('', self::placement([], ['end' => '2027-03-31'])->dateValue());
		$this->assertSame([], (new FlowCalendarPlacement(new Flow(), ['id' => 'n'], 'o', []))->config());
	}//end testTheDateValueIsTheTrimmedStringTheTriggerNames()

	/**
	 * A new moment carries the flow, node, record, date value and due moment.
	 *
	 * @return void
	 */
	public function testANewMomentCarriesThePlacement(): void {
		$due = new DateTime('2027-03-01 00:00:00');
		$moment = self::placement(['dateProperty' => 'end'], ['end' => '2027-03-31'])->momentDueAt(due: $due);

		$this->assertSame('flow-1', $moment->getFlowUuid());
		$this->assertSame('reminder', $moment->getNodeId());
		$this->assertSame('o-1', $moment->getObjectUuid());
		$this->assertSame('2027-03-31', $moment->getDateValue());
		$this->assertSame($due, $moment->getDueAt());
	}//end testANewMomentCarriesThePlacement()

	/**
	 * The moment key names the placement's flow and trigger node, which the moment index looks it up by.
	 *
	 * @return void
	 */
	public function testTheMomentKeyIsTheFlowAndTheTriggerNode(): void {
		$key = self::placement([], [])->momentKey();

		$this->assertSame('flow-1', $key->flowUuid);
		$this->assertSame('reminder', $key->nodeId);
	}//end testTheMomentKeyIsTheFlowAndTheTriggerNode()

	/**
	 * No date value is never due, and a plain date with an offset is due that much earlier.
	 *
	 * @return void
	 */
	public function testTheDueMomentIsCountedFromTheDateValueAndOffset(): void {
		$calendars = $this->createMock(WorkingCalendarService::class);
		$calendars->expects($this->never())->method('resolve');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');
		$due = new FlowCalendarDue(calendars: $calendars, logger: $logger, clock: new TriggerCalendarMoment(new SlaCalculator()));

		$this->assertNull($due->dueAt(placement: self::placement(['dateProperty' => 'end'], [])));
		$this->assertNull($due->dueAt(placement: self::placement(['dateProperty' => 'end'], ['end' => 'someday'])));

		$at = $due->dueAt(placement: self::placement(['dateProperty' => 'end', 'offset' => ' -P30D '], ['end' => '2027-03-31']));
		$this->assertInstanceOf(DateTime::class, $at);
		$this->assertSame('2027-03-01', $at->format('Y-m-d'));
	}//end testTheDueMomentIsCountedFromTheDateValueAndOffset()
}//end class
