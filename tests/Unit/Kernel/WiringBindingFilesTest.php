<?php

/**
 * Unit tests for the binding map files of SearchWiring and NotificationsWiring.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel;

use OCA\OpenRegister\Notifications\NotificationsRegistrar;
use OCA\OpenRegister\Notifications\NotificationsWiring;
use OCA\OpenRegister\Search\SearchRegistrar;
use OCA\OpenRegister\Search\SearchWiring;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Each wiring reads its interface => class pairs from a JSON file beside it.
 */
#[CoversClass(\OCA\OpenRegister\Search\SearchWiring::class)]
#[CoversClass(\OCA\OpenRegister\Search\SearchRegistrar::class)]
#[CoversClass(\OCA\OpenRegister\Notifications\NotificationsWiring::class)]
#[CoversClass(\OCA\OpenRegister\Notifications\NotificationsRegistrar::class)]
final class WiringBindingFilesTest extends TestCase {

	/**
	 * The wiring, its registrar and the number of pairs its map holds.
	 *
	 * @return array<string, array{0: class-string, 1: class-string, 2: int}>
	 */
	public static function wirings(): array {
		return [
			'search'        => [SearchWiring::class, SearchRegistrar::class, 35],
			'notifications' => [NotificationsWiring::class, NotificationsRegistrar::class, 36],
		];
	}//end wirings()

	/**
	 * The map file names each interface once: json_decode would quietly keep only the last of two.
	 *
	 * @param class-string $wiring    The wiring class.
	 * @param class-string $registrar Its registrar.
	 * @param int          $count     The number of pairs.
	 *
	 * @return void
	 */
	#[DataProvider('wirings')]
	public function testTheMapFileBindsEachInterfaceOnce(string $wiring, string $registrar, int $count): void {
		$keys = [];
		preg_match_all(
			pattern: '/^\s*"((?:[^"\\\\]|\\\\.)+)"\s*:/m',
			subject: (string) file_get_contents(filename: constant(name: $wiring . '::MAP_FILE')),
			matches: $keys
		);

		$this->assertCount(expectedCount: $count, haystack: $keys[1]);
		$this->assertSame(expected: array_unique(array: $keys[1]), actual: $keys[1]);
		$this->assertCount(expectedCount: $count, haystack: $wiring::bindings());
	}//end testTheMapFileBindsEachInterfaceOnce()

	/**
	 * Every pair binds an existing interface to a class that implements it.
	 *
	 * @param class-string $wiring    The wiring class.
	 * @param class-string $registrar Its registrar.
	 * @param int          $count     The number of pairs.
	 *
	 * @return void
	 */
	#[DataProvider('wirings')]
	public function testEveryBoundClassImplementsItsInterface(string $wiring, string $registrar, int $count): void {
		foreach ($wiring::bindings() as $interface => $class) {
			$this->assertTrue(condition: interface_exists(interface: $interface), message: $interface . ' exists');
			$this->assertContains(needle: $interface, haystack: class_implements(object_or_class: $class), message: $class . ' implements ' . $interface);
		}
	}//end testEveryBoundClassImplementsItsInterface()

	/**
	 * The registrar hands out the same map its wiring reads.
	 *
	 * @param class-string $wiring    The wiring class.
	 * @param class-string $registrar Its registrar.
	 * @param int          $count     The number of pairs.
	 *
	 * @return void
	 */
	#[DataProvider('wirings')]
	public function testTheRegistrarHandsOutTheWiringMap(string $wiring, string $registrar, int $count): void {
		$this->assertSame(expected: $wiring::bindings(), actual: $registrar::bindings());
	}//end testTheRegistrarHandsOutTheWiringMap()
}//end class
