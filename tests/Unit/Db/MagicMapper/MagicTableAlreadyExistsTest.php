<?php

/**
 * MagicTableAlreadyExists: which failed CREATE TABLE means the table exists now.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use Exception;
use OCA\OpenRegister\Db\MagicMapper\MagicTableAlreadyExists;
use PDOException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableAlreadyExists::class)]
#[UsesClass(\OCA\OpenRegister\Exception\DatabaseErrorChain::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class MagicTableAlreadyExistsTest extends TestCase {

	/**
	 * A unique violation on PostgreSQL's type catalogue is a table created meanwhile; one on any other index is not.
	 *
	 * @return void
	 */
	public function testOnlyTheTypeCatalogueUniqueViolationMeansTheTableExists(): void {
		$typeClash = new Exception(
			message: 'Failed to create table',
			previous: new PDOException(message: 'SQLSTATE[23505]: Unique violation: 7 ERROR:  duplicate key value violates unique constraint "pg_type_typname_nsp_index"')
		);
		$otherClash = new Exception(
			message: 'Failed to create table',
			previous: new PDOException(message: 'SQLSTATE[23505]: Unique violation: 7 ERROR:  duplicate key value violates unique constraint "oc_openregister_registers_slug"')
		);

		$this->assertTrue(MagicTableAlreadyExists::isCause(failure: $typeClash));
		$this->assertFalse(MagicTableAlreadyExists::isCause(failure: $otherClash));
	}//end testOnlyTheTypeCatalogueUniqueViolationMeansTheTableExists()
}//end class
