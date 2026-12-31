<?php

/**
 * Direct test of which resolved RBAC match values are compared for equality.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper\RbacMatchSql;
use OCA\OpenRegister\Db\MagicMapper\RbacMatchValue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins RbacMatchValue::isEquality and that RbacMatchSql::isEqualityValue delegates.
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\RbacMatchValue::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\RbacMatchSql::class)]
final class RbacMatchValueTest extends TestCase {

	/**
	 * Values and whether they are compared for equality.
	 *
	 * @return array<string, array{0: mixed, 1: bool}>
	 */
	public static function values(): array {
		return [
			'a string' => ['behandelaar', true],
			'an empty string' => ['', true],
			'an int' => [7, true],
			'a float' => [1.5, true],
			'a numeric string' => ['42', true],
			'true' => [true, true],
			'false' => [false, true],
			'null' => [null, false],
			'a list' => [['a'], false],
			'an operator map' => [['$in' => ['a']], false],
		];
	}//end values()

	/**
	 * Strings, numbers and booleans are compared for equality; anything else is not.
	 *
	 * @param mixed $value    The resolved value.
	 * @param bool  $expected Whether it is compared for equality.
	 *
	 * @return void
	 */
	#[DataProvider('values')]
	public function testJudgesTheValue(mixed $value, bool $expected): void {
		$this->assertSame($expected, RbacMatchValue::isEquality(value: $value));
		$this->assertSame($expected, RbacMatchSql::isEqualityValue(value: $value));
	}//end testJudgesTheValue()
}//end class
