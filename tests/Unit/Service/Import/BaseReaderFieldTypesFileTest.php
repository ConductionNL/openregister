<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

use OCA\OpenRegister\Service\Import\AirtableBaseReader;
use OCA\OpenRegister\Service\Import\BaseColumn;
use OCA\OpenRegister\Service\Import\NocoDbBaseReader;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The field-type tables the NocoDB and Airtable readers read from the JSON
 * file beside each: every neutral type is a BaseColumn::TYPE_* value, no
 * computed type also has a neutral type, and the tables hold what the
 * readers held as constants.
 *
 * @covers \OCA\OpenRegister\Service\Import\NocoDbBaseReader
 * @covers \OCA\OpenRegister\Service\Import\AirtableBaseReader
 */
class BaseReaderFieldTypesFileTest extends TestCase {

	/**
	 * @param class-string $reader The reader class
	 * @param string       $table  The table's key in the JSON file
	 *
	 * @return array<int|string, string>
	 */
	private static function fieldTypes(string $reader, string $table): array {
		return (new ReflectionMethod($reader, 'fieldTypes'))->invoke(null, $table);
	}

	/**
	 * @return array<string, array{class-string}>
	 */
	public static function readers(): array {
		return ['nocodb' => [NocoDbBaseReader::class], 'airtable' => [AirtableBaseReader::class]];
	}

	/**
	 * @param class-string $reader The reader class
	 *
	 * @return void
	 *
	 * @dataProvider readers
	 */
	public function testEveryNeutralTypeIsABaseColumnType(string $reader): void {
		$neutral = [
			BaseColumn::TYPE_TEXT, BaseColumn::TYPE_INTEGER, BaseColumn::TYPE_NUMBER, BaseColumn::TYPE_BOOLEAN,
			BaseColumn::TYPE_DATE, BaseColumn::TYPE_DATETIME, BaseColumn::TYPE_EMAIL, BaseColumn::TYPE_URL,
			BaseColumn::TYPE_LIST, BaseColumn::TYPE_FILE,
		];

		$this->assertSame([], array_values(array_diff(self::fieldTypes($reader, 'types'), $neutral)));
		$this->assertSame([], array_values(array_intersect(self::fieldTypes($reader, 'computed'), array_keys(self::fieldTypes($reader, 'types')))));
	}

	public function testTheNocoDbTables(): void {
		$this->assertSame(
			[
				'ID', 'ForeignKey', 'Formula', 'Rollup', 'Lookup', 'Count',
				'CreatedTime', 'LastModifiedTime', 'CreatedBy', 'LastModifiedBy', 'AutoNumber', 'Button',
			],
			self::fieldTypes(NocoDbBaseReader::class, 'computed')
		);
		$this->assertCount(16, self::fieldTypes(NocoDbBaseReader::class, 'types'));
		$this->assertSame(BaseColumn::TYPE_NUMBER, self::fieldTypes(NocoDbBaseReader::class, 'types')['Currency']);
		$this->assertSame(BaseColumn::TYPE_FILE, self::fieldTypes(NocoDbBaseReader::class, 'types')['Attachment']);
	}

	public function testTheAirtableTables(): void {
		$this->assertSame(
			[
				'formula', 'rollup', 'lookup', 'multipleLookupValues', 'count', 'createdTime',
				'lastModifiedTime', 'createdBy', 'lastModifiedBy', 'autoNumber', 'button',
			],
			self::fieldTypes(AirtableBaseReader::class, 'computed')
		);
		$this->assertCount(13, self::fieldTypes(AirtableBaseReader::class, 'types'));
		$this->assertSame(BaseColumn::TYPE_INTEGER, self::fieldTypes(AirtableBaseReader::class, 'types')['rating']);
		$this->assertSame(BaseColumn::TYPE_FILE, self::fieldTypes(AirtableBaseReader::class, 'types')['multipleAttachments']);
	}
}
