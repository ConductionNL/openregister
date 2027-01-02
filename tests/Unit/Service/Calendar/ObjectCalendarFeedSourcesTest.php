<?php

/**
 * ObjectCalendarFeedSources: the object service is resolved once, when the feed first needs it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Calendar
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Calendar;

use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Search\SavedViewsInterface;
use OCA\OpenRegister\Service\Calendar\ObjectCalendarFeedSources;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * @spec openspec/specs/calendar-provider/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Service\Calendar\ObjectCalendarFeedSources::class)]
class ObjectCalendarFeedSourcesTest extends TestCase {

	public function testTheObjectServiceIsResolvedOnceAndReused(): void {
		$objects   = $this->createMock(ObjectOperationsInterface::class);
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->once())->method('get')->with(ObjectOperationsInterface::class)->willReturn($objects);
		$sources = new ObjectCalendarFeedSources(
			$container,
			$this->createMock(SchemaMapperInterface::class),
			$this->createMock(SavedViewsInterface::class),
			$this->createMock(IUserManager::class)
		);

		$this->assertSame($objects, $sources->objects());
		$this->assertSame($objects, $sources->objects());
	}

	public function testNothingIsResolvedUntilTheObjectsAreAsked(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$views   = $this->createMock(SavedViewsInterface::class);
		$users   = $this->createMock(IUserManager::class);

		$sources = new ObjectCalendarFeedSources($container, $schemas, $views, $users);

		$this->assertSame($schemas, $sources->schemas);
		$this->assertSame($views, $sources->views);
		$this->assertSame($users, $sources->userManager);
	}
}
