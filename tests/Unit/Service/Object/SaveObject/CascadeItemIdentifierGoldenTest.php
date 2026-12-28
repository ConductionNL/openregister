<?php

/**
 * OpenRegister CascadeItemIdentifierGoldenTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject;

use OCA\OpenRegister\Service\Object\SaveObject\CascadeItem;
use PHPUnit\Framework\TestCase;

/**
 * CascadeItem::isObjectIdentifier answers as the four inline patterns it carried before it asked UuidFormat.
 *
 * @covers \OCA\OpenRegister\Service\Object\SaveObject\CascadeItem
 */
class CascadeItemIdentifierGoldenTest extends TestCase {

	private const UUID = '550e8400-e29b-41d4-a716-446655440000';

	private const HEX = '550e8400e29b41d4a716446655440000';

	/**
	 * The patterns CascadeItem used before, all with the D modifier.
	 */
	private const BEFORE = [
		'/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD',
		'/^[0-9a-f]{32}$/iD',
		'/^[a-z]+-([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}|[0-9a-f]{32})$/iD',
		'/^[0-9]+$/D',
	];

	/**
	 * @return list<string>
	 */
	private static function corpus(): array {
		return [
			'', ' ', '0', '42', '42 ', "42\n", 'not-a-uuid', 'abc',
			self::UUID, strtoupper(self::UUID), self::UUID."\n", ' '.self::UUID, self::UUID.'0', substr(self::UUID, 1),
			'{'.self::UUID.'}', 'urn:uuid:'.self::UUID, 'g50e8400-e29b-41d4-a716-446655440000',
			self::HEX, strtoupper(self::HEX), self::HEX."\n", self::HEX.'0', substr(self::HEX, 1),
			'id-'.self::UUID, 'ID-'.strtoupper(self::UUID), 'id-'.self::UUID."\n", 'id2-'.self::UUID, '-'.self::UUID,
			'id-'.self::HEX, 'ID-'.strtoupper(self::HEX), 'id-'.self::HEX."\n", 'a-b-'.self::HEX,
		];
	}

	private static function before(string $value): bool {
		foreach (self::BEFORE as $pattern) {
			if (preg_match($pattern, $value) === 1) {
				return true;
			}
		}

		return false;
	}

	public function testEveryStringIsAnsweredAsBefore(): void {
		$accepted = 0;
		foreach (self::corpus() as $value) {
			$expected  = self::before($value);
			$accepted += (int) $expected;
			$this->assertSame($expected, CascadeItem::isObjectIdentifier($value), json_encode($value));
		}

		$this->assertSame(10, $accepted);
	}
}
