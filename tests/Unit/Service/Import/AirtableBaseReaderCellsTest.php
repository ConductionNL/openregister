<?php

/**
 * AirtableBaseReader: decimal numbers, collaborators, and links given as bare ids.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

use OCA\OpenRegister\Service\Import\AirtableBaseReader;
use OCA\OpenRegister\Service\Import\BaseColumn;
use OCA\OpenRegister\Service\Import\BaseExportDocuments;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AirtableBaseReader::class)]
#[UsesClass(BaseExportDocuments::class)]
#[UsesClass(BaseColumn::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseSet::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseTable::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseViewNames::class)]
final class AirtableBaseReaderCellsTest extends TestCase {

	/**
	 * The export file written for the test.
	 *
	 * @var string
	 */
	private string $path = '';

	/**
	 * Remove the export file.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		if ($this->path !== '') {
			@unlink($this->path);
		}
	}//end tearDown()

	/**
	 * A number with decimals is a number column, a collaborator reads as its
	 * e-mail, and a link given as a bare id is that id.
	 *
	 * @return void
	 */
	public function testDecimalsCollaboratorsAndBareLinks(): void {
		$base = [
			'name'   => 'Beheer',
			'tables' => [
				[
					'id'             => 'tbl1',
					'name'           => 'Taken',
					'primaryFieldId' => 'fld1',
					'fields'         => [
						['id' => 'fld1', 'name' => 'Naam', 'type' => 'singleLineText'],
						['id' => 'fld2', 'name' => 'Uren', 'type' => 'number', 'options' => ['precision' => 2]],
						['id' => 'fld3', 'name' => 'Eigenaar', 'type' => 'singleCollaborator'],
						['id' => 'fld4', 'name' => 'Volgt', 'type' => 'multipleRecordLinks', 'options' => ['linkedTableId' => 'tbl1']],
					],
					'records'        => [
						['id' => 'rec1', 'fields' => ['Naam' => 'Eén', 'Uren' => 1.5, 'Eigenaar' => ['email' => 'anna@example.org'], 'Volgt' => ['rec2']]],
						['id' => 'rec2', 'fields' => ['Naam' => 'Twee', 'Eigenaar' => 'bart@example.org']],
					],
				],
			],
		];
		$this->path = sys_get_temp_dir().'/airtable-'.bin2hex(random_bytes(4)).'.json';
		file_put_contents($this->path, (string) json_encode($base));

		$table = (new AirtableBaseReader())->read($this->path)->table('Taken');

		$this->assertSame(BaseColumn::TYPE_NUMBER, $table->columns[1]->type);
		$this->assertSame(1.5, $table->rows['rec1']['Uren']);
		$this->assertSame('anna@example.org', $table->rows['rec1']['Eigenaar']);
		$this->assertSame('bart@example.org', $table->rows['rec2']['Eigenaar']);
		$this->assertSame(['rec2'], $table->rows['rec1']['Volgt']);
	}//end testDecimalsCollaboratorsAndBareLinks()

	/**
	 * A document whose tables carry no fields, or whose tables are a map, is no base export.
	 *
	 * @return void
	 */
	public function testTablesWithoutFieldsAreNoBase(): void {
		foreach ([['tables' => []], ['tables' => [['name' => 'Taken']]], ['tables' => ['a' => ['fields' => []]]], ['tables' => 'x']] as $document) {
			$this->path = sys_get_temp_dir().'/airtable-'.bin2hex(random_bytes(4)).'.json';
			file_put_contents($this->path, (string) json_encode($document));
			try {
				(new AirtableBaseReader())->read($this->path);
				$this->fail('A document without field-carrying tables was read as a base.');
			} catch (\InvalidArgumentException $error) {
				$this->assertStringContainsString('not an Airtable base export', $error->getMessage());
			} finally {
				@unlink($this->path);
			}
		}

		$this->path = '';
	}//end testTablesWithoutFieldsAreNoBase()
}//end class
