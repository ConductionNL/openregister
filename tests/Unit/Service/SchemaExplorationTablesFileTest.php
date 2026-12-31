<?php

/**
 * Tests for schema-exploration-tables.json, the tables SchemaService explores a schema's data with.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/schema-property-exploration/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The tables file holds exactly what SchemaService's constants held before they moved to JSON.
 */
#[CoversNothing]
class SchemaExplorationTablesFileTest extends TestCase {

	/**
	 * The tables, in the order of the constants they replaced.
	 */
	private const TABLES = [
		'jsonTypeOfPhpType',
		'requiredWithNullsSuggestion',
		'numericRangeTypes',
		'internalPropertyNames',
		'formatPatterns',
		'stringPatterns',
		'undiscoveredProperty',
		'emptyValueAnalysis',
		'formatPriority',
		'stringFormats',
		'itemSchemaTypes',
	];

	/**
	 * The sha256 of those eleven constants as one JSON list, in that order.
	 */
	private const CONSTANTS_SHA256 = '88e36af33779d71db57c21ed767c93cc0bec439be9be152a471a44adfc737033';

	/**
	 * The decoded tables file.
	 *
	 * @return array<string, mixed>
	 */
	private static function tables(): array {
		$path = __DIR__.'/../../../lib/Service/schema-exploration-tables.json';
		return json_decode((string) file_get_contents($path), true, 8, JSON_THROW_ON_ERROR);
	}//end tables()

	/**
	 * The tables equal the constants they replaced, PHP_INT_MAX minimum lengths included.
	 *
	 * @return void
	 */
	public function testTablesEqualTheReplacedConstants(): void {
		$tables = self::tables();
		$values = array_map(static fn (string $key): mixed => $tables[$key], self::TABLES);

		$encoded = json_encode($values, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
		$this->assertSame(expected: self::CONSTANTS_SHA256, actual: hash('sha256', $encoded));
		$this->assertSame(expected: PHP_INT_MAX, actual: $tables['undiscoveredProperty']['min_length']);
	}//end testTablesEqualTheReplacedConstants()

	/**
	 * Every pattern compiles, and every table says what it is for.
	 *
	 * @return void
	 */
	public function testPatternsCompileAndTablesAreDescribed(): void {
		$tables = self::tables();
		foreach (array_merge($tables['formatPatterns'], $tables['stringPatterns']) as $pattern) {
			$this->assertNotFalse(condition: preg_match($pattern, ''), message: $pattern);
		}

		$this->assertSame(expected: self::TABLES, actual: array_keys($tables['_about']));
	}//end testPatternsCompileAndTablesAreDescribed()
}//end class
