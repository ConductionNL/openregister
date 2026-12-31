<?php

/**
 * MagicColumnNameClaimsTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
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
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Db\MagicMapper\MagicColumnNameClaims;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Two properties that sanitise to the same column name each get their own column: the first keeps it, the next gets
 * the first free numbered suffix, and the collision is logged.
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicColumnNameClaims::class)]
class MagicColumnNameClaimsTest extends TestCase {

	public function testAFreeColumnIsClaimedAsItIsWithoutAWarning(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$claims = new MagicColumnNameClaims(columns: [['name' => 'id'], ['name' => 'uuid']], logger: $logger);

		$this->assertSame('title', $claims->claim(propertyName: 'Title', column: 'title'));
	}//end testAFreeColumnIsClaimedAsItIsWithoutAWarning()

	public function testATakenColumnGetsTheFirstFreeSuffixAndAWarning(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'[MagicMapper] Column name collision after sanitisation; disambiguating',
			['propertyName' => 'first-name', 'collidingColumn' => 'first_name', 'resolvedColumn' => 'first_name_2']
		);

		$claims = new MagicColumnNameClaims(columns: [['name' => 'first_name'], ['name' => 'first_name_1']], logger: $logger);

		$this->assertSame('first_name_2', $claims->claim(propertyName: 'first-name', column: 'first_name'));
	}//end testATakenColumnGetsTheFirstFreeSuffixAndAWarning()

	public function testAClaimedColumnIsTakenForTheNextProperty(): void {
		$claims = new MagicColumnNameClaims(columns: [], logger: $this->createMock(LoggerInterface::class));

		$this->assertSame('name', $claims->claim(propertyName: 'name', column: 'name'));
		$this->assertSame('name_1', $claims->claim(propertyName: 'Name', column: 'name'));
		$this->assertSame('name_2', $claims->claim(propertyName: 'NAME', column: 'name'));
		$this->assertSame('name_1_1', $claims->claim(propertyName: 'name 1', column: 'name_1'));
	}//end testAClaimedColumnIsTakenForTheNextProperty()
}//end class
