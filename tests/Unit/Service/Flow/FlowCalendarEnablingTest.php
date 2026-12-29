<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use DateTime;
use DateTimeImmutable;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMoment;
use OCA\OpenRegister\Service\Flow\FlowCalendarEnabling;
use OCA\OpenRegister\Service\Flow\FlowCalendarIndex;
use OCA\OpenRegister\Service\Flow\FlowCalendarPlacement;
use OCA\OpenRegister\Service\Flow\FlowCalendarRecords;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The enabling bookkeeping of a calendar trigger: when it was enabled, the
 * records placed on enabling, the skip count, and forgetting a disabled flow.
 *
 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#1-calendar-trigger
 */
class FlowCalendarEnablingTest extends TestCase {

	/**
	 * In-memory app config.
	 *
	 * @var array<string, string>
	 */
	private array $config = [];

	/**
	 * The calendar triggers and the index writer.
	 *
	 * @var FlowCalendarIndex&MockObject
	 */
	private FlowCalendarIndex&MockObject $index;

	/**
	 * The records that exist on enabling.
	 *
	 * @var FlowCalendarRecords&MockObject
	 */
	private FlowCalendarRecords&MockObject $records;

	/**
	 * Mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->config  = [];
		$this->index   = $this->createMock(FlowCalendarIndex::class);
		$this->records = $this->createMock(FlowCalendarRecords::class);
	}//end setUp()

	/**
	 * The bookkeeping over one trigger whose flow was saved on 1 February 2027.
	 *
	 * @param bool $enabled Whether its flow is enabled.
	 *
	 * @return FlowCalendarEnabling
	 */
	private function enabling(bool $enabled=true): FlowCalendarEnabling {
		$flow = new Flow();
		$flow->setUuid('flow-1');
		$flow->setEnabled($enabled);
		$flow->setOwner('admin');
		$flow->setUpdated(new DateTime('2027-02-01T12:00:00+00:00'));
		$node = ['id' => 'reminder', 'type' => FlowCalendarIndex::NODE_TYPE, 'config' => ['register' => 'contracts', 'schema' => 'contracten']];
		$this->index->method('triggers')->willReturn([['flow' => $flow, 'node' => $node]]);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(fn (string $app, string $key, string $default=''): string => ($this->config[$key] ?? $default));
		$appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->config[$key] = $value;
				return true;
			}
		);
		$appConfig->method('deleteKey')->willReturnCallback(
			function (string $app, string $key): void {
				unset($this->config[$key]);
			}
		);

		return new FlowCalendarEnabling(index: $this->index, records: $this->records, appConfig: $appConfig, logger: new NullLogger());
	}//end enabling()

	public function testAFirstTickRecordsTheSaveAsTheEnablingAndPlacesTheExistingRecords(): void {
		$this->records->expects($this->once())->method('recordsOf')->with('contracts', 'contracten')->willReturn(['c-1' => ['einddatum' => '2027-03-01']]);
		$this->index->expects($this->once())->method('place')->with($this->callback(static fn (FlowCalendarPlacement $p): bool => $p->objectUuid === 'c-1'));

		$enabling = $this->enabling();
		$enabled  = $enabling->noteEnabling(now: new DateTimeImmutable('2027-02-01T12:05:00+00:00'));

		$key = $enabling->key(flowUuid: 'flow-1', nodeId: 'reminder');
		$this->assertSame([$key], array_keys($enabled));
		$this->assertSame((new DateTime('2027-02-01T12:00:00+00:00'))->getTimestamp(), $enabled[$key]['enabledAt']);
		$this->assertSame('0', $this->config['flow_cal_skipped_' . $key]);
	}//end testAFirstTickRecordsTheSaveAsTheEnablingAndPlacesTheExistingRecords()

	public function testALaterTickKeepsTheRecordedEnablingAndPlacesNothing(): void {
		$enabling = $this->enabling();
		$key      = $enabling->key(flowUuid: 'flow-1', nodeId: 'reminder');
		$this->config['flow_cal_enabled_' . $key] = '1000';
		$this->records->expects($this->never())->method('recordsOf');

		$enabled = $enabling->noteEnabling(now: new DateTimeImmutable('2027-02-01T12:05:00+00:00'));

		$this->assertSame(1000, $enabled[$key]['enabledAt']);
	}//end testALaterTickKeepsTheRecordedEnablingAndPlacesNothing()

	public function testADisabledFlowIsLeftOutAndItsEnablingForgotten(): void {
		$enabling = $this->enabling(enabled: false);
		$key      = $enabling->key(flowUuid: 'flow-1', nodeId: 'reminder');
		$this->config['flow_cal_enabled_' . $key] = '1000';

		$this->assertSame([], $enabling->noteEnabling(now: new DateTimeImmutable('2027-02-01T12:05:00+00:00')));
		$this->assertArrayNotHasKey('flow_cal_enabled_' . $key, $this->config);
	}//end testADisabledFlowIsLeftOutAndItsEnablingForgotten()

	public function testEachSkippedMomentIsCountedOnItsTrigger(): void {
		$enabling = $this->enabling();
		$moment   = new FlowMoment();
		$moment->setFlowUuid('flow-1');
		$moment->setNodeId('reminder');

		$this->assertSame(0, $enabling->skippedBeforeEnabling(flowUuid: 'flow-1', nodeId: 'reminder'));
		$enabling->countSkipped(moment: $moment);
		$enabling->countSkipped(moment: $moment);

		$this->assertSame(2, $enabling->skippedBeforeEnabling(flowUuid: 'flow-1', nodeId: 'reminder'));
		$this->assertSame(0, $enabling->skippedBeforeEnabling(flowUuid: 'flow-1', nodeId: 'other'));
	}//end testEachSkippedMomentIsCountedOnItsTrigger()

	public function testTheKeyIsADigestOfFlowAndNode(): void {
		$this->assertSame(md5('flow-1|reminder'), $this->enabling()->key(flowUuid: 'flow-1', nodeId: 'reminder'));
	}//end testTheKeyIsADigestOfFlowAndNode()
}//end class
