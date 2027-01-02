<?php

/**
 * RegisterContextKeyTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Service\Object\SaveObject\RegisterContextKey;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A register entity keys by its id, a non-empty id or reference keys as a
 * reference, and anything else names no register.
 */
#[CoversClass(RegisterContextKey::class)]
final class RegisterContextKeyTest extends TestCase {

	/**
	 * A register entity keys by its id.
	 *
	 * @return void
	 */
	public function testARegisterEntityKeysByItsId(): void {
		$register = new Register();
		$register->setId(42);

		$this->assertSame('id:42', (new RegisterContextKey())->keyOf(register: $register));
	}//end testARegisterEntityKeysByItsId()

	/**
	 * The values that key as a reference, or as nothing.
	 *
	 * @return array<string, array{0: mixed, 1: string|null}>
	 */
	public static function values(): array {
		return [
			'an int id'        => [7, 'ref:7'],
			'a slug'           => ['zaken', 'ref:zaken'],
			'a uuid'           => ['6f1c1e2a-0000-4000-8000-000000000001', 'ref:6f1c1e2a-0000-4000-8000-000000000001'],
			'an empty string'  => ['', null],
			'null'             => [null, null],
			'an array'         => [['id' => 1], null],
			'a float'          => [1.5, null],
		];
	}//end values()

	/**
	 * Each value keys as expected.
	 *
	 * @param mixed       $register The register in context.
	 * @param string|null $expected The key.
	 *
	 * @return void
	 */
	#[DataProvider('values')]
	public function testKeysAValue(mixed $register, ?string $expected): void {
		$this->assertSame($expected, (new RegisterContextKey())->keyOf(register: $register));
	}//end testKeysAValue()
}//end class
