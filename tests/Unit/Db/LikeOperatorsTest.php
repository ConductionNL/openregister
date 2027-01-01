<?php

/**
 * LikeOperators tests.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use Doctrine\DBAL\Platforms\MySQL80Platform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SqlitePlatform;
use OCA\OpenRegister\Db\LikeOperator;
use OCA\OpenRegister\Db\LikeOperatorInterface;
use OCA\OpenRegister\Db\LikeOperators;
use PHPUnit\Framework\TestCase;

/**
 * The factory hands out a `like` operator built for the platform it is given.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-like-filter-matches-a-substring-ignoring-case
 */
class LikeOperatorsTest extends TestCase {
	/**
	 * Each platform gets an operator that writes that platform's condition.
	 *
	 * @return void
	 */
	public function testForPlatformBuildsTheOperatorForThatPlatform(): void {
		$postgres = LikeOperators::forPlatform(new PostgreSQLPlatform());
		$sqlite   = LikeOperators::forPlatform(new SqlitePlatform());
		$mysql    = LikeOperators::forPlatform(new MySQL80Platform());

		$this->assertInstanceOf(LikeOperatorInterface::class, $postgres);
		$this->assertInstanceOf(LikeOperator::class, $postgres);
		$this->assertSame(LikeOperator::PLATFORM_POSTGRES, $postgres->platform());
		$this->assertSame(LikeOperator::PLATFORM_SQLITE, $sqlite->platform());
		$this->assertSame(LikeOperator::PLATFORM_MYSQL, $mysql->platform());

		$this->assertSame('CAST(name AS TEXT) ILIKE :p', $postgres->condition('name', ':p'));
		$this->assertSame("LOWER(CAST(name AS TEXT)) LIKE LOWER(:p) ESCAPE '\\'", $sqlite->condition('name', ':p'));
		$this->assertSame('LOWER(CAST(name AS CHAR)) LIKE LOWER(:p)', $mysql->condition('name', ':p'));
	}//end testForPlatformBuildsTheOperatorForThatPlatform()

	/**
	 * An unknown platform object falls back to the MySQL dialect, and every call
	 * returns a fresh operator.
	 *
	 * @return void
	 */
	public function testForPlatformFallsBackToMysqlAndBuildsAFreshOperator(): void {
		$platform = new \stdClass();

		$first  = LikeOperators::forPlatform($platform);
		$second = LikeOperators::forPlatform($platform);

		$this->assertSame(LikeOperator::PLATFORM_MYSQL, $first->platform());
		$this->assertNotSame($first, $second);
		$this->assertSame('%a\\%b\\_c%', $first->pattern('a%b_c'));
		$this->assertSame(['x', '2'], $first->terms(['x', '', 2, null]));
	}//end testForPlatformFallsBackToMysqlAndBuildsAFreshOperator()
}//end class
