<?php

/**
 * Unit tests for the binding map files of DbRegistrar and FilesRegistrar.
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

use OCA\OpenRegister\Db\DbRegistrar;
use OCA\OpenRegister\Files\FilesRegistrar;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Each registrar reads its interface => class pairs from a JSON file beside it.
 */
#[CoversClass(\OCA\OpenRegister\Db\DbRegistrar::class)]
#[CoversClass(\OCA\OpenRegister\Files\FilesRegistrar::class)]
final class RegistrarBindingFilesTest extends TestCase {

	/**
	 * The registrar and the number of pairs its map holds.
	 *
	 * @return array<string, array{0: class-string, 1: int}>
	 */
	public static function registrars(): array {
		return [
			'db'    => [DbRegistrar::class, 99],
			'files' => [FilesRegistrar::class, 61],
		];
	}//end registrars()

	/**
	 * The map file names each interface once: json_decode would quietly keep only the last of two.
	 *
	 * @param class-string $registrar The registrar.
	 * @param int          $count     The number of pairs.
	 *
	 * @return void
	 */
	#[DataProvider('registrars')]
	public function testTheMapFileBindsEachInterfaceOnce(string $registrar, int $count): void {
		$keys = [];
		preg_match_all(
			pattern: '/^\s*"((?:[^"\\\\]|\\\\.)+)"\s*:/m',
			subject: (string) file_get_contents(filename: constant(name: $registrar . '::MAP_FILE')),
			matches: $keys
		);

		$this->assertCount(expectedCount: $count, haystack: $keys[1]);
		$this->assertSame(expected: array_unique(array: $keys[1]), actual: $keys[1]);
		$this->assertCount(expectedCount: $count, haystack: $registrar::bindings());
	}//end testTheMapFileBindsEachInterfaceOnce()

	/**
	 * Every pair binds an existing interface to a class that implements it.
	 *
	 * @param class-string $registrar The registrar.
	 * @param int          $count     The number of pairs.
	 *
	 * @return void
	 */
	#[DataProvider('registrars')]
	public function testEveryBoundClassImplementsItsInterface(string $registrar, int $count): void {
		foreach ($registrar::bindings() as $interface => $class) {
			$this->assertTrue(condition: interface_exists(interface: $interface), message: $interface . ' exists');
			$this->assertContains(needle: $interface, haystack: class_implements(object_or_class: $class), message: $class . ' implements ' . $interface);
		}
	}//end testEveryBoundClassImplementsItsInterface()
}//end class
