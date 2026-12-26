<?php

/**
 * RbacTableColumnsTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\RbacTableColumns;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Which match blocks name a column the queried table lacks (openregister#11364).
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
#[CoversClass(RbacTableColumns::class)]
final class RbacTableColumnsTest extends TestCase {

	/**
	 * A table that has every column except depublication_date.
	 *
	 * @return RbacTableColumns
	 */
	private function tableWithoutDepublicationDate(): RbacTableColumns {
		return new RbacTableColumns(hasColumn: static fn (string $column): bool => $column !== 'depublication_date');
	}//end tableWithoutDepublicationDate()

	/**
	 * A block that names the missing column, in any spelling of the key, is reported.
	 *
	 * @return void
	 */
	public function testABlockNamingTheMissingColumnIsReported(): void {
		$table = $this->tableWithoutDepublicationDate();

		$this->assertTrue($table->namesAMissingColumn(block: ['depublicationDate' => 'x']));
		$this->assertTrue($table->namesAMissingColumn(block: ['status' => 'open', 'depublication_date' => 'x']));
	}//end testABlockNamingTheMissingColumnIsReported()

	/**
	 * A block over present columns, or an empty block, is not.
	 *
	 * @return void
	 */
	public function testABlockOverPresentColumnsIsNotReported(): void {
		$table = $this->tableWithoutDepublicationDate();

		$this->assertFalse($table->namesAMissingColumn(block: ['status' => 'open', '_owner' => '$userId']));
		$this->assertFalse($table->namesAMissingColumn(block: []));
	}//end testABlockOverPresentColumnsIsNotReported()

	/**
	 * The check asks for the lowercased column name.
	 *
	 * @return void
	 */
	public function testTheColumnIsAskedForInLowercase(): void {
		$asked = [];
		$table = new RbacTableColumns(
			hasColumn: static function (string $column) use (&$asked): bool {
				$asked[] = $column;
				return true;
			}
		);

		$table->namesAMissingColumn(block: ['publicationDate' => 'x']);

		$this->assertSame(['publication_date'], $asked);
	}//end testTheColumnIsAskedForInLowercase()
}//end class
