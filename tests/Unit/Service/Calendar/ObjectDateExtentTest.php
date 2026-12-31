<?php

/**
 * Unit tests for ObjectDateExtent.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Calendar;

use OCA\OpenRegister\Service\Calendar\ObjectDateExtent;
use OCA\OpenRegister\Service\Calendar\ObjectDateLayout;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Calendar\ObjectDateExtent::class)]
#[CoversClass(\OCA\OpenRegister\Service\Calendar\ObjectDateLayout::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class ObjectDateExtentTest extends TestCase {

	/**
	 * An extent without arguments declares neither an end property nor a length.
	 *
	 * @return void
	 */
	public function testDeclaresNoEndByDefault(): void {
		$extent = new ObjectDateExtent();

		self::assertNull(actual: $extent->endProperty);
		self::assertNull(actual: $extent->durationMinutes);
	}//end testDeclaresNoEndByDefault()

	/**
	 * A layout hands out the extent it was given, with its end property and length.
	 *
	 * @return void
	 */
	public function testLayoutCarriesTheExtent(): void {
		$extent = new ObjectDateExtent(endProperty: 'endsAt', durationMinutes: 45);
		$layout = new ObjectDateLayout(summaryTemplate: '{title}', extent: $extent, attendeesProperty: null, locationProperty: 'room');

		self::assertSame(expected: $extent, actual: $layout->extent);
		self::assertSame(expected: 'endsAt', actual: $layout->extent->endProperty);
		self::assertSame(expected: 45, actual: $layout->extent->durationMinutes);
		self::assertSame(expected: 'room', actual: $layout->locationProperty);
	}//end testLayoutCarriesTheExtent()
}//end class
