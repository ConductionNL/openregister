<?php

/**
 * Unit tests for FileSidebarRows: the file columns of a schema and the title
 * an object row is listed under in the file sidebar.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/files-sidebar-tabs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Files\Service\FileSidebarRows;
use PHPUnit\Framework\TestCase;

final class FileSidebarRowsTest extends TestCase {
	public function testFileColumnsAreTheSnakeAndOriginalNamesOfFileProperties(): void {
		$schema = new Schema();
		$schema->setProperties(
			[
				'signedContract' => ['type' => 'file'],
				'bijlagen'       => ['type' => 'array', 'items' => ['type' => 'file']],
				'title'          => ['type' => 'string'],
				'tags'           => ['type' => 'array', 'items' => ['type' => 'string']],
			]
		);

		$this->assertSame(
			['signed_contract', 'signedContract', 'bijlagen'],
			(new FileSidebarRows())->fileColumns($schema)
		);
	}//end testFileColumnsAreTheSnakeAndOriginalNamesOfFileProperties()

	public function testASchemaWithoutFilePropertiesHasNoFileColumns(): void {
		$schema = new Schema();
		$schema->setProperties(['title' => ['type' => 'string']]);

		$this->assertSame([], (new FileSidebarRows())->fileColumns($schema));
	}//end testASchemaWithoutFilePropertiesHasNoFileColumns()

	public function testTitleTakesTheFirstTitleLikeColumnThenUuidThenId(): void {
		$rows = new FileSidebarRows();

		$this->assertSame('Besluit', $rows->title(['name' => '', 'label' => 'Besluit', 'description' => 'x']));
		$this->assertSame('uuid-1', $rows->title(['title' => '', 'uuid' => 'uuid-1', 'id' => 3]));
		$this->assertSame('Object 3', $rows->title(['uuid' => '', 'id' => 3]));
		$this->assertSame('Object unknown', $rows->title([]));
	}//end testTitleTakesTheFirstTitleLikeColumnThenUuidThenId()
}//end class
