<?php

/**
 * Tests for BindingMap.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use JsonException;
use OCA\OpenRegister\Service\BindingMap;
use OCA\OpenRegister\Service\ContractBindings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\BindingMap::class)]
class BindingMapTest extends TestCase {

	/**
	 * A map file's pairs are returned as written, and the file is read once.
	 *
	 * @return void
	 */
	public function testReadsThePairsOnce(): void {
		$file = tempnam(sys_get_temp_dir(), 'bindings');
		file_put_contents($file, '{"A\\\\FooInterface": "A\\\\Foo", "A\\\\BarInterface": "A\\\\Bar"}');

		self::assertSame(['A\\FooInterface' => 'A\\Foo', 'A\\BarInterface' => 'A\\Bar'], BindingMap::read(file: $file));

		file_put_contents($file, '{}');
		self::assertCount(2, BindingMap::read(file: $file));
		unlink($file);
	}//end testReadsThePairsOnce()

	/**
	 * A broken map file fails loudly instead of registering nothing.
	 *
	 * @return void
	 */
	public function testBrokenFileThrows(): void {
		$file = tempnam(sys_get_temp_dir(), 'bindings');
		file_put_contents($file, '{"A\\\\FooInterface": ');

		$this->expectException(JsonException::class);
		try {
			BindingMap::read(file: $file);
		} finally {
			unlink($file);
		}
	}//end testBrokenFileThrows()

	/**
	 * The contract map file holds only class names: no nested values, no empty names.
	 *
	 * @return void
	 */
	public function testContractMapHoldsOnlyClassNames(): void {
		$pairs = BindingMap::read(file: ContractBindings::MAP_FILE);

		self::assertGreaterThan(100, count($pairs));
		foreach ($pairs as $contract => $service) {
			self::assertMatchesRegularExpression('/^OCA\\\\OpenRegister\\\\[A-Za-z0-9_\\\\]+$/', $contract);
			self::assertMatchesRegularExpression('/^OCA\\\\OpenRegister\\\\[A-Za-z0-9_\\\\]+$/', $service);
		}
	}//end testContractMapHoldsOnlyClassNames()
}//end class
