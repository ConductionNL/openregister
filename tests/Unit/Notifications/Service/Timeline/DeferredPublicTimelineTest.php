<?php

/**
 * DeferredPublicTimelineTest: the public timeline is resolved on the first read, not when it is built.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Service\Timeline
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Timeline;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Notifications\Service\Timeline\DeferredPublicTimeline;
use OCA\OpenRegister\Notifications\Service\Timeline\PublicTimeline;
use OCA\OpenRegister\Notifications\Service\Timeline\PublicTimelineInterface;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * Building the deferred timeline touches nothing, so the note service can be
 * built through the object timeline without the container looping back to it.
 */
final class DeferredPublicTimelineTest extends TestCase {

	public function testBuildingItResolvesNothing(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects(self::never())->method('get');

		$timeline = new DeferredPublicTimeline(container: $container);

		self::assertInstanceOf(PublicTimelineInterface::class, $timeline);
	}//end testBuildingItResolvesNothing()

	public function testEveryReadReachesOnePublicTimelineWithTheSameArguments(): void {
		$object = new ObjectEntity();
		$entries = [['id' => 'e1', 'kind' => 'note', 'message' => 'Hallo', 'fields' => [], 'occurredAt' => null]];

		$inner = $this->createMock(PublicTimelineInterface::class);
		$inner->expects(self::exactly(2))
			->method('forObject')
			->with($object, 7)
			->willReturn($entries);

		$container = $this->createMock(ContainerInterface::class);
		$container->expects(self::once())
			->method('get')
			->with(PublicTimeline::class)
			->willReturn($inner);

		$timeline = new DeferredPublicTimeline(container: $container);

		self::assertSame($entries, $timeline->forObject(object: $object, limit: 7));
		self::assertSame($entries, $timeline->forObject(object: $object, limit: 7));
	}//end testEveryReadReachesOnePublicTimelineWithTheSameArguments()
}//end class
