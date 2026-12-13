<?php

/**
 * ObjectTimelineTest: the timeline port hands every call to its service, unchanged.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectTimelineInterface;
use OCA\OpenRegister\Notifications\Service\ObjectTimeline;
use OCA\OpenRegister\Notifications\Service\Timeline\PublicTimelineInterface;
use Psr\Container\ContainerInterface;
use OCA\OpenRegister\Notifications\Service\TimelineVisibilityServiceInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Each port method reaches exactly one service with the same arguments and
 * returns its answer; the port's constants are today's literals.
 */
final class ObjectTimelineTest extends TestCase {

	private TimelineVisibilityServiceInterface&MockObject $visibility;

	private PublicTimelineInterface&MockObject $publicTimeline;

	private ContainerInterface&MockObject $container;

	private ObjectTimeline $timeline;

	protected function setUp(): void {
		$this->visibility = $this->createMock(TimelineVisibilityServiceInterface::class);
		$this->publicTimeline = $this->createMock(PublicTimelineInterface::class);
		$this->container = $this->createMock(ContainerInterface::class);
		$this->container->method('get')->with(PublicTimelineInterface::class)->willReturn($this->publicTimeline);
		$this->timeline = new ObjectTimeline(visibility: $this->visibility, container: $this->container);
	}//end setUp()

	/**
	 * Building the port asks the container for nothing: PublicTimeline takes
	 * NoteServiceInterface and NoteService takes this port, so resolving the
	 * public timeline at construction closes a container cycle.
	 */
	public function testConstructionResolvesNoPublicTimeline(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects(self::never())->method('get');

		$timeline = new ObjectTimeline(visibility: $this->visibility, container: $container);
		$this->visibility->expects(self::once())->method('normalise')->with('public')->willReturn('public');

		self::assertSame('public', $timeline->normalise(value: 'public'));
	}//end testConstructionResolvesNoPublicTimeline()

	public function testItIsThePort(): void {
		self::assertInstanceOf(ObjectTimelineInterface::class, $this->timeline);
	}//end testItIsThePort()

	public function testTheConstantsAreTodaysLiterals(): void {
		self::assertSame('internal', ObjectTimelineInterface::INTERNAL);
		self::assertSame('public', ObjectTimelineInterface::PUBLIC_ENTRY);
		self::assertSame(TimelineVisibilityServiceInterface::INTERNAL, ObjectTimelineInterface::INTERNAL);
		self::assertSame(TimelineVisibilityServiceInterface::PUBLIC_ENTRY, ObjectTimelineInterface::PUBLIC_ENTRY);
	}//end testTheConstantsAreTodaysLiterals()

	public function testNormaliseAsksTheVisibilityService(): void {
		$this->visibility->expects(self::once())->method('normalise')->with('PUBLIC')->willReturn('public');

		self::assertSame('public', $this->timeline->normalise(value: 'PUBLIC'));
	}//end testNormaliseAsksTheVisibilityService()

	public function testMayManageAsksTheVisibilityService(): void {
		$object = new ObjectEntity();
		$this->visibility->expects(self::once())->method('mayManage')->with($object)->willReturn(true);

		self::assertTrue($this->timeline->mayManage(object: $object));
	}//end testMayManageAsksTheVisibilityService()

	public function testMayManagePassesNoObjectThrough(): void {
		$this->visibility->expects(self::once())->method('mayManage')->with(null)->willReturn(false);

		self::assertFalse($this->timeline->mayManage(object: null));
	}//end testMayManagePassesNoObjectThrough()

	public function testEffectiveFilterAsksTheVisibilityService(): void {
		$object = new ObjectEntity();
		$this->visibility->expects(self::once())->method('effectiveFilter')->with($object, 'internal')->willReturn('public');

		self::assertSame('public', $this->timeline->effectiveFilter(object: $object, requested: 'internal'));
	}//end testEffectiveFilterAsksTheVisibilityService()

	public function testFilterRowsAsksTheVisibilityService(): void {
		$rows = [['visibility' => 'public'], ['visibility' => 'internal']];
		$this->visibility->expects(self::once())->method('filterRows')->with($rows, 'public')->willReturn([$rows[0]]);

		self::assertSame([$rows[0]], $this->timeline->filterRows(rows: $rows, filter: 'public'));
	}//end testFilterRowsAsksTheVisibilityService()

	public function testIsTimelineIntegrationAsksTheVisibilityService(): void {
		$this->visibility->expects(self::once())->method('isTimelineIntegration')->with('notes')->willReturn(true);

		self::assertTrue($this->timeline->isTimelineIntegration(integrationId: 'notes'));
	}//end testIsTimelineIntegrationAsksTheVisibilityService()

	public function testPublicEntriesAsksThePublicTimeline(): void {
		$object = new ObjectEntity();
		$this->publicTimeline->expects(self::once())->method('forObject')->with($object, 10)->willReturn([['id' => 1]]);
		$this->visibility->expects(self::never())->method(self::anything());

		self::assertSame([['id' => 1]], $this->timeline->publicEntries(object: $object, limit: 10));
	}//end testPublicEntriesAsksThePublicTimeline()

	public function testPublicEntriesDefaultsToFifty(): void {
		$object = new ObjectEntity();
		$this->publicTimeline->expects(self::once())->method('forObject')->with($object, 50)->willReturn([]);

		self::assertSame([], $this->timeline->publicEntries(object: $object));
	}//end testPublicEntriesDefaultsToFifty()
}//end class
