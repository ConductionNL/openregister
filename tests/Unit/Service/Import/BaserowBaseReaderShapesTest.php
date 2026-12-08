<?php

/**
 * BaserowBaseReader reads the export shapes and field types the fixture does not carry.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Import
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Service\Import\BaseColumn;
use OCA\OpenRegister\Service\Import\BaserowBaseReader;
use PHPUnit\Framework\TestCase;

/**
 * An export wrapped in `applications`, a database without tables, and decimal and date-time fields.
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-006
 */
final class BaserowBaseReaderShapesTest extends TestCase {

	/** @var list<string> */
	private array $files = [];

	protected function tearDown(): void {
		foreach ($this->files as $path) {
			@unlink($path);
		}
	}

	private function file(mixed $document): string {
		$path = (string) tempnam(sys_get_temp_dir(), 'or_baserow_');
		file_put_contents($path, (string) json_encode($document));
		$this->files[] = $path;
		return $path;
	}

	/**
	 * One database holding the given tables.
	 *
	 * @param mixed $tables The tables.
	 */
	private static function database(mixed $tables): array {
		return [['id' => 1, 'name' => 'Metingen', 'type' => 'database', 'tables' => $tables]];
	}

	private static function table(array $fields, array $rows=[]): array {
		return ['id' => 10, 'name' => 'Metingen', 'fields' => $fields, 'views' => [], 'rows' => $rows];
	}

	public function testAnExportWrappingItsApplicationsInAnObjectReadsAsTheBareList(): void {
		$set = (new BaserowBaseReader())->read($this->file(['applications' => self::database([self::table([['id' => 1, 'type' => 'text', 'name' => 'Naam', 'primary' => true]])])]));

		$this->assertSame('Metingen', $set->name);
		$this->assertSame(['Metingen'], array_keys($set->tables));
	}

	public function testADatabaseWithoutTablesIsRefusedNamingIt(): void {
		foreach ([[], 'geen'] as $tables) {
			try {
				(new BaserowBaseReader())->read($this->file(self::database($tables)));
				$this->fail('a database without tables was read');
			} catch (InvalidArgumentException $error) {
				$this->assertSame('The Baserow database "Metingen" holds no tables.', $error->getMessage());
			}
		}
	}

	public function testANumberWithDecimalsIsANumberAndADateWithTimeIsADateTime(): void {
		$set = (new BaserowBaseReader())->read($this->file(self::database([self::table([
			['id' => 1, 'type' => 'text', 'name' => 'Naam', 'primary' => true],
			['id' => 2, 'type' => 'number', 'name' => 'Waarde', 'primary' => false, 'number_decimal_places' => 2],
			['id' => 3, 'type' => 'number', 'name' => 'Aantal', 'primary' => false, 'number_decimal_places' => 0],
			['id' => 4, 'type' => 'date', 'name' => 'Gemeten', 'primary' => false, 'date_include_time' => true],
			['id' => 5, 'type' => 'date', 'name' => 'Dag', 'primary' => false, 'date_include_time' => false],
		])])));

		$types = [];
		foreach ($set->tables['Metingen']->columns as $column) {
			$types[$column->name] = $column->type;
		}

		$this->assertSame(
			[
				'Naam'    => BaseColumn::TYPE_STRING,
				'Waarde'  => BaseColumn::TYPE_NUMBER,
				'Aantal'  => BaseColumn::TYPE_INTEGER,
				'Gemeten' => BaseColumn::TYPE_DATETIME,
				'Dag'     => BaseColumn::TYPE_DATE,
			],
			$types
		);
	}
}
