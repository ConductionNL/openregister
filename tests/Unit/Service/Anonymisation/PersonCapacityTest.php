<?php

/**
 * The capacity suggestion a batch of detected people is given, from the settings, the officials and the context.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Anonymisation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Anonymisation;

use OCA\OpenRegister\Kernel\Contracts\CapacityPolicy;
use OCA\OpenRegister\Kernel\Contracts\Files\RedactionSettingsInterface;
use OCA\OpenRegister\Service\Anonymisation\OfficialsDirectory;
use OCA\OpenRegister\Service\Anonymisation\PersonCapacity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * forBatch gives a callable that answers only the capacity and where it came from.
 */
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\CapacitySuggester::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\CapacityPolicy::class)]
#[CoversClass(\OCA\OpenRegister\Service\Anonymisation\PersonCapacity::class)]
final class PersonCapacityTest extends TestCase {
	/**
	 * Without settings or officials the context decides, and nothing known is unknown.
	 *
	 * @return void
	 */
	public function testWithoutSettingsTheContextDecides(): void {
		$suggest = (new PersonCapacity())->forBatch();

		self::assertSame(
			['capacity' => CapacityPolicy::PROFESSIONAL, 'capacitySource' => 'role-words'],
			$suggest('Anna Jansen', 'Dit is behandeld door Anna Jansen.')
		);
		self::assertSame(
			['capacity' => CapacityPolicy::UNKNOWN, 'capacitySource' => 'none'],
			$suggest('Anna Jansen', 'Zij woont in Utrecht.')
		);
	}//end testWithoutSettingsTheContextDecides()

	/**
	 * The officials are read once, from the source the settings name, and match a name regardless of case and spacing.
	 *
	 * @return void
	 */
	public function testTheOfficialsOfTheConfiguredSourceAreUsed(): void {
		$source   = ['groups' => ['council']];
		$settings = $this->createMock(RedactionSettingsInterface::class);
		$settings->method('capacityPolicy')->willReturn(CapacityPolicy::fromStored(null));
		$settings->method('officialsSource')->willReturn($source);
		$directory = $this->createMock(OfficialsDirectory::class);
		$directory->expects($this->once())->method('officials')->with($source)->willReturn(
			[['name' => 'Jan  de Wit', 'capacity' => CapacityPolicy::PUBLIC_OFFICE]]
		);

		$suggest = (new PersonCapacity($settings, $directory))->forBatch();

		self::assertSame(
			['capacity' => CapacityPolicy::PUBLIC_OFFICE, 'capacitySource' => 'officials-register'],
			$suggest('JAN DE WIT', 'Zonder rol in de tekst.')
		);
		self::assertSame(
			['capacity' => CapacityPolicy::PUBLIC_OFFICE, 'capacitySource' => 'officials-register'],
			$suggest('jan de wit', 'Nog een keer.')
		);
	}//end testTheOfficialsOfTheConfiguredSourceAreUsed()

	/**
	 * A name that is not an official falls back to the role words of its context.
	 *
	 * @return void
	 */
	public function testAnUnlistedNameFallsBackToTheContext(): void {
		$settings = $this->createMock(RedactionSettingsInterface::class);
		$settings->method('capacityPolicy')->willReturn(CapacityPolicy::fromStored(null));
		$settings->method('officialsSource')->willReturn(null);
		$directory = $this->createMock(OfficialsDirectory::class);
		$directory->method('officials')->willReturn([['name' => 'Jan de Wit', 'capacity' => CapacityPolicy::PUBLIC_OFFICE]]);

		$suggest = (new PersonCapacity($settings, $directory))->forBatch();

		self::assertSame(
			['capacity' => CapacityPolicy::PUBLIC_OFFICE, 'capacitySource' => 'role-words'],
			$suggest('Piet Bakker', 'Wethouder Piet Bakker sprak.')
		);
	}//end testAnUnlistedNameFallsBackToTheContext()
}//end class
