<?php

/**
 * Unit tests for FileSidebarTable.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service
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

namespace OCA\OpenRegister\Tests\Unit\Files\Service;
use DateTimeImmutable;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Files\Service\FileSidebarTable;
use PHPUnit\Framework\TestCase;

/**
 * The magic table a file's sidebar reads, and the register and schema it shows.
 */
class FileSidebarTableTest extends TestCase {

	/**
	 * A table over register 5 and schema 7, with the given titles.
	 *
	 * @param string|null $registerTitle The register's title.
	 * @param string|null $schemaTitle   The schema's title.
	 *
	 * @return FileSidebarTable
	 */
	private function table(?string $registerTitle, ?string $schemaTitle): FileSidebarTable {
		$register = new Register();
		$register->setId(5);
		$register->setTitle($registerTitle);
		$schema = new Schema();
		$schema->setId(7);
		$schema->setTitle($schemaTitle);

		return new FileSidebarTable(register: $register, schema: $schema);
	}//end table()

	/**
	 * The table is named after the register and schema ids.
	 *
	 * @return void
	 */
	public function testTheTableIsNamedAfterRegisterAndSchema(): void {
		$this->assertSame(expected: 'openregister_table_5_7', actual: $this->table(registerTitle: 'Zaken', schemaTitle: 'Zaak')->tableName());
	}//end testTheTableIsNamedAfterRegisterAndSchema()

	/**
	 * The summaries carry the id and the title.
	 *
	 * @return void
	 */
	public function testTheSummariesCarryIdAndTitle(): void {
		$table = $this->table(registerTitle: 'Zaken', schemaTitle: 'Zaak');

		$this->assertSame(expected: ['id' => 5, 'title' => 'Zaken'], actual: $table->registerSummary());
		$this->assertSame(expected: ['id' => 7, 'title' => 'Zaak'], actual: $table->schemaSummary());
	}//end testTheSummariesCarryIdAndTitle()

	/**
	 * Without a title the summary names the kind and the id, never a blank.
	 *
	 * @return void
	 */
	public function testWithoutATitleTheSummaryNamesKindAndId(): void {
		$table = $this->table(registerTitle: null, schemaTitle: null);

		$this->assertSame(expected: ['id' => 5, 'title' => 'Register 5'], actual: $table->registerSummary());
		$this->assertSame(expected: ['id' => 7, 'title' => 'Schema 7'], actual: $table->schemaSummary());
	}//end testWithoutATitleTheSummaryNamesKindAndId()
}//end class
