<?php

/**
 * OrganisationBoundaryTest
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

use OCA\OpenRegister\Db\MagicMapper\OrganisationBoundary;
use OCA\OpenRegister\Db\MagicMapper\OrganisationScopeTable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * An organisation boundary scopes the table of its register and schema; the scope table is named when either is set.
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\OrganisationBoundary::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\OrganisationScopeTable::class)]
class OrganisationBoundaryTest extends TestCase {

	public function testTheScopeTableCarriesTheRegisterAndSchema(): void {
		$table = (new OrganisationBoundary(registerId: 3, schemaId: 12))->scopeTable();

		$this->assertInstanceOf(OrganisationScopeTable::class, $table);
		$this->assertSame(3, $table->registerId);
		$this->assertSame(12, $table->schemaId);
		$this->assertTrue($table->isNamed());
	}//end testTheScopeTableCarriesTheRegisterAndSchema()

	public function testEitherIdNamesTheTable(): void {
		$this->assertTrue((new OrganisationBoundary(registerId: 3, schemaId: null))->scopeTable()->isNamed());
		$this->assertTrue((new OrganisationBoundary(registerId: null, schemaId: 12))->scopeTable()->isNamed());
	}//end testEitherIdNamesTheTable()

	public function testNeitherIdLeavesTheTableUnnamed(): void {
		$this->assertFalse((new OrganisationBoundary(registerId: null, schemaId: null))->scopeTable()->isNamed());
	}//end testNeitherIdLeavesTheTableUnnamed()

	public function testTheBoundaryDefaultsToNoOrglessRowsAndNoCrossBranch(): void {
		$boundary = new OrganisationBoundary(registerId: 3, schemaId: 12);

		$this->assertFalse($boundary->withOrgless);
		$this->assertNull($boundary->crossBranch);
	}//end testTheBoundaryDefaultsToNoOrglessRowsAndNoCrossBranch()
}//end class
