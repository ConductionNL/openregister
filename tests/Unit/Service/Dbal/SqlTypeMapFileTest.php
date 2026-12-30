<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Dbal;

use Doctrine\DBAL\Types\Types;
use OCA\OpenRegister\Service\Dbal\SqlTypeMapper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The type map SqlTypeMapper reads from sql-type-map.json: keyed by DBAL type
 * names, each mapped to a JSON-Schema type and an optional format.
 */
#[CoversClass(\OCA\OpenRegister\Service\Dbal\SqlTypeMapper::class)]
class SqlTypeMapFileTest extends TestCase {

	/**
	 * @return array<string, array{0: string, 1: string|null}>
	 */
	private static function typeMap(): array {
		return (new ReflectionMethod(SqlTypeMapper::class, 'typeMap'))->invoke(null);
	}

	public function testTheMapNamesDbalTypesAndJsonSchemaTypes(): void {
		$known = ['string', 'integer', 'number', 'boolean', 'object', 'array'];
		$dbal  = (new \ReflectionClass(Types::class))->getConstants();

		$this->assertCount(23, self::typeMap());
		foreach (self::typeMap() as $typeName => [$jsonType, $format]) {
			$this->assertContains($typeName, $dbal, $typeName);
			$this->assertContains($jsonType, $known, $typeName);
			$this->assertTrue($format === null || $format !== '', $typeName);
		}
	}

	public function testTheFormatsOfTheTemporalAndGuidTypes(): void {
		$map = self::typeMap();

		$this->assertSame(['string', 'uuid'], $map[Types::GUID]);
		$this->assertSame(['string', 'date'], $map[Types::DATE_IMMUTABLE]);
		$this->assertSame(['string', 'time'], $map[Types::TIME_MUTABLE]);
		$this->assertSame(['string', 'date-time'], $map[Types::DATETIMETZ_IMMUTABLE]);
		$this->assertSame(['integer', null], $map[Types::BIGINT]);
	}
}
