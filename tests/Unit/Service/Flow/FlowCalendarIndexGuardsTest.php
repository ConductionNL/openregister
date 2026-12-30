<?php

/**
 * FlowCalendarIndex guards: the per-request trigger cache, records without
 * a uuid, a working calendar that cannot be resolved and a date value that
 * holds no date.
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
 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#1-calendar-trigger
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use DateTime;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Db\FlowMoment;
use OCA\OpenRegister\Db\FlowMomentMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Flow\FlowCalendarDue;
use OCA\OpenRegister\Service\Flow\FlowCalendarIndex;
use OCA\OpenRegister\Service\Flow\FlowCalendarPlacement;
use OCA\OpenRegister\Service\Flow\FlowTriggerSlugsInterface;
use OCA\OpenRegister\Service\Flow\Nodes\TriggerCalendarMoment;
use OCA\OpenRegister\Service\Flow\Timer\SlaCalculator;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Guards of the calendar-trigger index.
 */
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowCalendarIndex::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowCalendarDue::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\TriggerCalendarMoment::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowMoment::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowMomentKey::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\StoredEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow\FlowSelection::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\SlaCalculator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowCalendarPlacement::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class FlowCalendarIndexGuardsTest extends TestCase {

	/**
	 * The index rows.
	 *
	 * @var FlowMomentMapper&MockObject
	 */
	private FlowMomentMapper&MockObject $moments;

	/**
	 * The flow finder.
	 *
	 * @var FlowMapperInterface&MockObject
	 */
	private FlowMapperInterface&MockObject $flows;

	/**
	 * The working calendars.
	 *
	 * @var WorkingCalendarService&MockObject
	 */
	private WorkingCalendarService&MockObject $calendars;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Fresh doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->moments   = $this->createMock(FlowMomentMapper::class);
		$this->flows     = $this->createMock(FlowMapperInterface::class);
		$this->calendars = $this->createMock(WorkingCalendarService::class);
		$this->logger    = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * The index under test.
	 *
	 * @return FlowCalendarIndex The index.
	 */
	private function index(): FlowCalendarIndex {
		return new FlowCalendarIndex(
			flows: $this->flows,
			moments: $this->moments,
			slugs: $this->createMock(FlowTriggerSlugsInterface::class),
			due: new FlowCalendarDue(calendars: $this->calendars, logger: $this->logger, clock: new TriggerCalendarMoment(new SlaCalculator()))
		);
	}//end index()

	/**
	 * A flow in organisation org-1.
	 *
	 * @return Flow The flow.
	 */
	private static function flow(): Flow {
		$flow = new Flow();
		$flow->setUuid('flow-1');
		$flow->setOrganisation('org-1');

		return $flow;
	}//end flow()

	/**
	 * The triggers are read once per request.
	 *
	 * @return void
	 */
	public function testTheTriggersAreReadOncePerRequest(): void {
		$flow = self::flow();
		$flow->setNodes([['id' => 'r', 'type' => FlowCalendarIndex::NODE_TYPE], ['id' => ' ', 'type' => FlowCalendarIndex::NODE_TYPE]]);
		$this->flows->expects($this->once())->method('findWithNodeType')->willReturn([$flow]);

		$index = $this->index();
		$first = $index->triggers();

		$this->assertCount(1, $first);
		$this->assertSame($first, $index->triggers());
	}//end testTheTriggersAreReadOncePerRequest()

	/**
	 * A record without a uuid is neither indexed nor removed.
	 *
	 * @return void
	 */
	public function testARecordWithoutAUuidIsIgnored(): void {
		$this->flows->expects($this->never())->method('findWithNodeType');
		$this->moments->expects($this->never())->method('deleteForObject');

		$index = $this->index();
		$index->index(object: new ObjectEntity());
		$index->remove(objectUuid: '');
	}//end testARecordWithoutAUuidIsIgnored()

	/**
	 * A working calendar that cannot be resolved is logged and removes the moment.
	 *
	 * @return void
	 */
	public function testAnUnresolvableCalendarIsLoggedAndRemovesTheMoment(): void {
		$existing = new FlowMoment();
		$existing->setDueAt(new DateTime('2027-01-01'));
		$this->moments->method('findMoment')->willReturn($existing);
		$this->moments->expects($this->once())->method('delete')->with($existing);
		$this->calendars->expects($this->once())->method('resolve')->with('nl-holidays', 'org-1')->willThrowException(new RuntimeException('no such calendar'));
		$this->logger->expects($this->once())->method('warning')->with(
			'[FlowCalendarIndex] A calendar trigger\'s moment cannot be counted: no such calendar',
			$this->callback(static fn (array $ctx): bool => $ctx['flow'] === 'flow-1')
		);

		$this->index()->place(
			placement: new FlowCalendarPlacement(
				flow: self::flow(),
				node: ['id' => 'r', 'config' => ['dateProperty' => 'end', 'workingCalendar' => ' nl-holidays ', 'offset' => '-P1D']],
				objectUuid: 'o-1',
				data: ['end' => '2027-03-31']
			)
		);
	}//end testAnUnresolvableCalendarIsLoggedAndRemovesTheMoment()

	/**
	 * A date value that holds no date places nothing.
	 *
	 * @return void
	 */
	public function testAValueThatIsNoDatePlacesNothing(): void {
		$this->moments->method('findMoment')->willReturn(null);
		$this->moments->expects($this->never())->method('insert');
		$this->moments->expects($this->never())->method('delete');
		$this->logger->expects($this->never())->method('warning');

		$this->index()->place(placement: new FlowCalendarPlacement(flow: self::flow(), node: ['id' => 'r', 'config' => ['dateProperty' => 'end']], objectUuid: 'o-1', data: ['end' => 'someday']));
	}//end testAValueThatIsNoDatePlacesNothing()
}//end class
