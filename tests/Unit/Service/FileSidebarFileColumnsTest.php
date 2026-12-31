<?php

/**
 * Characterisation of FileSidebarService::fileColumns(): which schema properties count as
 * file properties and the magic-table column names they map to.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Files\Service\FileSidebarService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Files\Service\FileSidebarService::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class FileSidebarFileColumnsTest extends TestCase {

	/**
	 * The file properties' snake_case columns and their own names, in order, without duplicates.
	 *
	 * @return void
	 */
	public function testFilePropertiesMapToTheirColumns(): void {
		$schema = new Schema();
		$schema->setProperties([
			'title'        => ['type' => 'string'],
			'mainDocument' => ['type' => 'file'],
			'attachments'  => ['type' => 'array', 'items' => ['type' => 'file']],
			'tags'         => ['type' => 'array', 'items' => ['type' => 'string']],
			'broken'       => 'file',
			'PDF-Scan 2'   => ['type' => 'file'],
		]);

		$this->assertSame(
			expected: ['main_document', 'mainDocument', 'attachments', 'pdf_scan_2', 'PDF-Scan 2'],
			actual: $this->fileColumns(schema: $schema)
		);
	}//end testFilePropertiesMapToTheirColumns()

	/**
	 * A schema without file properties, or without properties, has no file columns.
	 *
	 * @return void
	 */
	public function testASchemaWithoutFilePropertiesHasNone(): void {
		$schema = new Schema();
		$schema->setProperties(['name' => ['type' => 'string']]);
		$this->assertSame(expected: [], actual: $this->fileColumns(schema: $schema));
		$this->assertSame(expected: [], actual: $this->fileColumns(schema: new Schema()));
	}//end testASchemaWithoutFilePropertiesHasNone()

	/**
	 * Call the private static fileColumns().
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return list<string>
	 */
	private function fileColumns(Schema $schema): array {
		$method = new \ReflectionMethod(objectOrMethod: FileSidebarService::class, method: 'fileColumns');
		return $method->invoke(null, $schema);
	}//end fileColumns()
}//end class
