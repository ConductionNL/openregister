<?php

/**
 * ExampleSetTaskCalendarTailTest: a container that answers something other than the calendar services.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Service\ExampleSet\ExampleSetTaskCalendar;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use stdClass;

/**
 * ExampleSetTaskCalendar::ensureFor() without usable calendar services.
 */
#[CoversClass(ExampleSetTaskCalendar::class)]
class ExampleSetTaskCalendarTailTest extends TestCase {

	/**
	 * When the container answers objects that are not the CalDAV backend and locator, no calendar is made.
	 *
	 * @return void
	 */
	public function testServicesOfTheWrongTypeMakeNoCalendar(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->exactly(2))->method('get')->willReturn(new stdClass());

		$this->assertFalse((new ExampleSetTaskCalendar(container: $container))->ensureFor(uid: 'esra'));
	}//end testServicesOfTheWrongTypeMakeNoCalendar()
}//end class
