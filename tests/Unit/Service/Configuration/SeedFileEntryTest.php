<?php

/**
 * Tests for SeedFileEntry: the status, counts and named failures of one seed file.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Service\Configuration\SeedFileEntry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SeedFileEntry::class)]
class SeedFileEntryTest extends TestCase {

	private function importResult(array $overrides = []): array {
		return array_replace_recursive(
			[
				'registers' => [],
				'schemas'   => [],
				'objects'   => [],
				'skipped'   => ['registers' => 0, 'schemas' => 0, 'objects' => 0],
				'unchanged' => ['objects' => 0],
				'failed'    => ['schemas' => [], 'objects' => []],
			],
			$overrides
		);
	}//end importResult()

	public function testAnImportedFileCountsWhatTheImportReturned(): void {
		$entry = SeedFileEntry::fromResult(file: 'a.json', result: $this->importResult(['registers' => ['r'], 'schemas' => ['s', 't'], 'objects' => ['o']]));

		self::assertSame('a.json', $entry['file']);
		self::assertSame(SeedFileEntry::FILE_IMPORTED, $entry['status']);
		self::assertSame(
			[
				'registers' => ['imported' => 1, 'skipped' => 0, 'failed' => 0],
				'schemas'   => ['imported' => 2, 'skipped' => 0, 'failed' => 0],
				'objects'   => ['imported' => 1, 'skipped' => 0, 'failed' => 0],
			],
			$entry['counts']
		);
		self::assertSame([], $entry['failures']);
	}//end testAnImportedFileCountsWhatTheImportReturned()

	public function testAFileWithNothingNewIsUnchangedAndCountsTheUnchangedObjectsAsSkipped(): void {
		$entry = SeedFileEntry::fromResult(file: 'a.json', result: $this->importResult(['unchanged' => ['objects' => 2], 'skipped' => ['objects' => 1]]));

		self::assertSame(SeedFileEntry::FILE_UNCHANGED, $entry['status']);
		self::assertSame(3, $entry['counts']['objects']['skipped']);
	}//end testAFileWithNothingNewIsUnchangedAndCountsTheUnchangedObjectsAsSkipped()

	public function testAFailedObjectFailsTheFileAndIsNotAlsoCountedAsSkipped(): void {
		$entry = SeedFileEntry::fromResult(
			file: 'a.json',
			result: $this->importResult(['objects' => ['o'], 'skipped' => ['objects' => 1], 'failed' => ['objects' => [['slug' => 'o-2', 'error' => 'duplicate']]]])
		);

		self::assertSame(SeedFileEntry::FILE_FAILED, $entry['status']);
		self::assertSame(['imported' => 1, 'skipped' => 0, 'failed' => 1], $entry['counts']['objects']);
		self::assertSame([['file' => 'a.json', 'entity' => 'object', 'slug' => 'o-2', 'reason' => 'duplicate']], $entry['failures']);
	}//end testAFailedObjectFailsTheFileAndIsNotAlsoCountedAsSkipped()

	public function testASchemaWithoutASlugIsNamedByItsKey(): void {
		$entry = SeedFileEntry::fromResult(file: 'a.json', result: $this->importResult(['failed' => ['schemas' => [['key' => 'naamloos', 'error' => 'no slug']]]]));

		self::assertSame([['file' => 'a.json', 'entity' => 'schema', 'slug' => 'naamloos', 'reason' => 'no slug']], $entry['failures']);
		self::assertSame(1, $entry['counts']['schemas']['failed']);
	}//end testASchemaWithoutASlugIsNamedByItsKey()

	public function testARefusedFileHasZeroCountsAndOneFileFailure(): void {
		$entry = SeedFileEntry::refused(file: '../x.json', reason: 'outside the directory');

		self::assertSame(SeedFileEntry::FILE_REFUSED, $entry['status']);
		foreach (SeedFileEntry::KINDS as $kind) {
			self::assertSame(['imported' => 0, 'skipped' => 0, 'failed' => 0], $entry['counts'][$kind]);
		}

		self::assertSame([['file' => '../x.json', 'entity' => 'file', 'slug' => '', 'reason' => 'outside the directory']], $entry['failures']);
	}//end testARefusedFileHasZeroCountsAndOneFileFailure()

	public function testAFileThatFailedAsAWholeIsFailedWithOneFileFailure(): void {
		$entry = SeedFileEntry::failed(file: 'a.json', reason: 'not valid JSON');

		self::assertSame(SeedFileEntry::FILE_FAILED, $entry['status']);
		self::assertSame(['imported' => 0, 'skipped' => 0, 'failed' => 0], $entry['counts']['objects']);
		self::assertSame([['file' => 'a.json', 'entity' => 'file', 'slug' => '', 'reason' => 'not valid JSON']], $entry['failures']);
	}//end testAFileThatFailedAsAWholeIsFailedWithOneFileFailure()
}//end class
