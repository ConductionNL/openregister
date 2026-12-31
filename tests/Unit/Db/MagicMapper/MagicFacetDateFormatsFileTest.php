<?php

/**
 * MagicFacetDateFormatsFileTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicFacetHandler;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * MagicFacetHandler reads its date histogram tables from
 * magic-facet-date-formats.json beside the class.
 */
class MagicFacetDateFormatsFileTest extends TestCase {

	/**
	 * One table, as the handler reads it.
	 *
	 * @param string $table The table name.
	 *
	 * @return array<string, mixed>
	 */
	private static function table(string $table): array {
		$method = new ReflectionMethod(MagicFacetHandler::class, 'dateTable');

		return $method->invoke(null, $table);
	}

	public function testTheKeySuffixesTurnAYearOrDayIntoItsRange(): void {
		$this->assertSame(['year' => ['-01-01', '-12-31'], 'day' => ['', '']], self::table('keySuffixes'));
	}

	public function testThePostgresPatternsCoverEveryInterval(): void {
		$this->assertSame(
			['day' => 'YYYY-MM-DD', 'week' => 'IYYY-IW', 'month' => 'YYYY-MM', 'year' => 'YYYY', 'quarter' => 'YYYY-"Q"Q'],
			self::table('postgres')
		);
	}

	public function testTheMysqlPatternsCoverEveryIntervalButQuarter(): void {
		$mysql = self::table('mysql');

		$this->assertSame(['day' => '%Y-%m-%d', 'week' => '%x-%v', 'year' => '%Y', 'month' => '%Y-%m'], $mysql);
		$this->assertArrayNotHasKey('quarter', $mysql);
	}
}//end class
