<?php

/**
 * The rule tables DatabaseConstraintMessages reads from database-constraint-messages.json.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Exception
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Exception;

use OCA\OpenRegister\Exception\DatabaseConstraintMessages;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * @spec exclude refactor: the tables moved out of DatabaseConstraintMessages unchanged, no capability of their own
 */
class DatabaseConstraintMessageTablesTest extends TestCase {

	/**
	 * Read one table through the class's own reader.
	 *
	 * @param string $name The table.
	 *
	 * @return array{rules: list<array{0: list<string>, 1: string}>, fallback: string} The table.
	 */
	private static function table(string $name): array {
		$reader = new ReflectionMethod(DatabaseConstraintMessages::class, 'table');

		return $reader->invoke(null, $name);
	}

	public function testEachTableHasOrderedRulesAndAFallback(): void {
		foreach (['duplicate', 'general'] as $name) {
			$table = self::table($name);

			$this->assertSame(['rules', 'fallback'], array_keys($table), $name);
			$this->assertTrue(array_is_list($table['rules']), $name);
			foreach ($table['rules'] as [$needles, $sentence]) {
				$this->assertTrue(array_is_list($needles), $name);
				$this->assertNotSame([], $needles, $name);
				$this->assertIsString($sentence, $name);
			}
		}
	}

	public function testTheSlugIndexesAreMatchedBeforeTheGenericUniqueRule(): void {
		$needles = array_column(self::table('duplicate')['rules'], 0);

		$this->assertSame(
			[
				['schemas_organisation_slug_unique', 'schemas_org_app_slug_unique'],
				['registers_organisation_slug_unique', 'registers_org_app_slug_unique'],
				['unique'],
			],
			$needles
		);
	}

	public function testTheSqlstateRuleComesLastSoTheSpecificRulesWin(): void {
		$needles = array_column(self::table('general')['rules'], 0);

		$this->assertSame(['SQLSTATE'], end($needles));
		$this->assertCount(5, $needles);
	}

	public function testTheSentencesStillReachTheCaller(): void {
		$this->assertSame(
			'Required information is missing. Please fill in all required fields and try again.',
			DatabaseConstraintMessages::forMessage('SQLSTATE[23000]: Column cannot be null', 'schema')
		);
	}
}
