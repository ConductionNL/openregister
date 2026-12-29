<?php

/**
 * Architecture test: the SPARQL adapter writes no SQL and touches no database API.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Sparql\Planner
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sparql\Planner;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Scenario "Static check" (REQ-SEA-008): `lib/Service/Sparql/**` holds no SQL string and no
 * `IDBConnection` or `QueryBuilder` use; every read goes through `MagicMapper::executePlan()`.
 *
 * @coversNothing
 */
final class SparqlNoSqlArchitectureTest extends TestCase {

	private const SQL = '/\b(SELECT\s+(?:DISTINCT\s+)?[\w*"`.]+(?:\s*,\s*[\w*"`.]+)*\s+FROM'
		.'|INSERT\s+INTO|UPDATE\s+[\w"`]+\s+SET|DELETE\s+FROM|JOIN\s+[\w"`]+\s+ON)\b/i';

	/**
	 * The PHP files of the adapter.
	 *
	 * @return list<string>
	 */
	private static function files(): array {
		$root  = dirname(__DIR__, 5).'/lib/Service/Sparql';
		$files = [];
		foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
			if ($file->getExtension() === 'php') {
				$files[] = $file->getPathname();
			}
		}

		sort($files);

		return $files;
	}//end files()

	/**
	 * No file names the database API, and no string literal is SQL.
	 *
	 * @return void
	 */
	public function testTheAdapterHasNoSqlAndNoDatabaseApi(): void {
		$files = self::files();
		$this->assertNotEmpty($files);
		foreach ($files as $file) {
			foreach (token_get_all((string) file_get_contents($file)) as $token) {
				if (is_array($token) === false) {
					continue;
				}

				if ($token[0] === T_STRING || $token[0] === T_NAME_QUALIFIED || $token[0] === T_NAME_FULLY_QUALIFIED) {
					$this->assertDoesNotMatchRegularExpression('/IDBConnection|QueryBuilder/', $token[1], $file);
				}

				if ($token[0] === T_CONSTANT_ENCAPSED_STRING || $token[0] === T_ENCAPSED_AND_WHITESPACE) {
					$this->assertDoesNotMatchRegularExpression(self::SQL, $token[1], $file.': '.$token[1]);
				}
			}
		}
	}//end testTheAdapterHasNoSqlAndNoDatabaseApi()

	/**
	 * The check itself catches SQL and the database API.
	 *
	 * @return void
	 */
	public function testTheCheckCatchesSqlAndTheDatabaseApi(): void {
		$this->assertMatchesRegularExpression(self::SQL, "'SELECT a.x, b.y FROM'");
		$this->assertMatchesRegularExpression(self::SQL, "'DELETE FROM oc_x'");
		$this->assertDoesNotMatchRegularExpression(self::SQL, "'SELECT'");
		$this->assertMatchesRegularExpression('/IDBConnection|QueryBuilder/', 'IQueryBuilder');
	}//end testTheCheckCatchesSqlAndTheDatabaseApi()
}//end class
