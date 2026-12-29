<?php

/**
 * The tables FileSidebarService reads from file-sidebar-tables.json.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service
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

namespace OCA\OpenRegister\Tests\Unit\Files\Service;

use OCA\OpenRegister\Files\Service\FileSidebarService;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * @spec exclude refactor: the tables moved out of FileSidebarService unchanged, no capability of their own
 */
class FileSidebarTablesTest extends TestCase {

	/**
	 * Read one table through the service's own reader.
	 *
	 * @param string $name The table.
	 *
	 * @return array<array-key, mixed> The table.
	 */
	private static function table(string $name): array {
		$reader = new ReflectionMethod(FileSidebarService::class, 'table');

		return $reader->invoke(null, $name);
	}

	public function testANotExtractedFileReportsNothingFoundWithItsTypes(): void {
		$this->assertSame(
			[
				'extractionStatus' => 'none',
				'chunkCount' => 0,
				'entityCount' => 0,
				'riskLevel' => 'none',
				'extractedAt' => null,
				'entities' => [],
				'anonymized' => false,
				'anonymizedAt' => null,
				'anonymizedFileId' => null,
				'textSearched' => false,
			],
			self::table('notExtracted')
		);
	}

	public function testTheSystemColumnsIncludeTheIdentityAndTextColumns(): void {
		$columns = self::table('systemColumns');

		$this->assertTrue(array_is_list($columns));
		foreach (['id', 'uuid', 'register', 'schema', 'owner', 'organisation', 'textContent'] as $column) {
			$this->assertContains($column, $columns);
		}
		$this->assertSame($columns, array_values(array_unique($columns)));
	}
}
