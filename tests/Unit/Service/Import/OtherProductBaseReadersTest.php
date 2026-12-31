<?php

/**
 * The Airtable and NocoDB readers give the same two-table base as the Baserow one.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Service\Import\AirtableBaseReader;
use OCA\OpenRegister\Service\Import\BaseColumn;
use OCA\OpenRegister\Service\Import\BaseExportDocuments;
use OCA\OpenRegister\Service\Import\BaseSchemaProposer;
use OCA\OpenRegister\Service\Import\BaseSetReaderInterface;
use OCA\OpenRegister\Service\Import\NocoDbBaseReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ZipArchive;

#[CoversClass(AirtableBaseReader::class)]
#[CoversClass(NocoDbBaseReader::class)]
#[CoversClass(BaseExportDocuments::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseColumn::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseSet::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseTable::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseSchemaProposer::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Import\BaseViewNames::class)]
final class OtherProductBaseReadersTest extends TestCase {

	private const FIXTURES = __DIR__.'/../../../Fixtures/import/';

	/** @var list<string> */
	private array $temporary = [];

	protected function tearDown(): void {
		foreach ($this->temporary as $path) {
			@unlink($path);
		}
	}

	/**
	 * @return array<string, array{BaseSetReaderInterface, string, string, string}>
	 */
	public static function readers(): array {
		return [
			'airtable' => [new AirtableBaseReader(), 'airtable-projecten-taken.json', 'recP1', 'recT1'],
			'nocodb'   => [new NocoDbBaseReader(), 'nocodb-projecten-taken.json', '1', '1'],
		];
	}

	#[DataProvider('readers')]
	public function testTheExportReadsAsTwoTablesWithTypedColumnsAndOneLink(BaseSetReaderInterface $reader, string $fixture, string $project, string $task): void {
		$set = $reader->read(self::FIXTURES.$fixture);

		$this->assertSame('Projectbeheer', $set->name);
		$this->assertSame($reader->format(), $set->source);
		$this->assertSame(['Projecten', 'Taken'], array_keys($set->tables));
		$this->assertSame(['Naam' => BaseColumn::TYPE_STRING, 'Budget' => BaseColumn::TYPE_INTEGER], self::types($set->table('Projecten')->columns));

		$taken = $set->table('Taken');
		$link  = $taken->columns[1];
		$this->assertSame('Project', $link->name);
		$this->assertTrue($link->isLink());
		$this->assertSame('Projecten', $link->linkTable);
		$this->assertFalse($link->multiple);
		$this->assertTrue($taken->columns[0]->primary);
		$this->assertSame('Riolering', $set->table('Projecten')->rows[$project]['Naam']);
		$this->assertSame(12000, $set->table('Projecten')->rows[$project]['Budget']);
		$this->assertSame([$project], $taken->rows[$task]['Project']);
		$this->assertSame('nieuw', $taken->rows[$task]['Status']);
		$this->assertSame('2026-12-01', $taken->rows[$task]['Deadline']);
		$this->assertFalse($taken->rows[$task]['Afgerond']);
	}

	#[DataProvider('readers')]
	public function testTheProposalHasTwoSchemasOneRelationAndNamesTheDanglingLink(BaseSetReaderInterface $reader, string $fixture, string $project, string $task): void {
		$proposal = (new BaseSchemaProposer())->propose($reader->read(self::FIXTURES.$fixture));

		$this->assertSame(['Projecten', 'Taken'], array_keys($proposal['schemas']));
		$this->assertCount(1, $proposal['relations']);
		$this->assertCount(1, $proposal['outcomes']);
		$this->assertSame('Taken', $proposal['outcomes'][0]['table']);
		$this->assertStringContainsString('99', $proposal['outcomes'][0]['missing']);
	}

	#[DataProvider('readers')]
	public function testAZipArchiveReadsTheSameAsItsJson(BaseSetReaderInterface $reader, string $fixture, string $project, string $task): void {
		$path = (string) tempnam(sys_get_temp_dir(), 'base');
		$this->temporary[] = $path;
		$zip = new ZipArchive();
		$zip->open($path, ZipArchive::OVERWRITE);
		$zip->addFromString('README.txt', 'not json');
		$zip->addFromString('base.json', (string) file_get_contents(self::FIXTURES.$fixture));
		$zip->close();

		$this->assertEquals($reader->read(self::FIXTURES.$fixture), $reader->read($path));
	}

	#[DataProvider('readers')]
	public function testAnotherProductsExportIsRefused(BaseSetReaderInterface $reader, string $fixture, string $project, string $task): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('is not a');
		$reader->read(self::FIXTURES.'baserow-projecten-taken.json');
	}

	public function testComputedAndSystemColumnsAndTheInverseLinkAreLeftOut(): void {
		$projecten = (new NocoDbBaseReader())->read(self::FIXTURES.'nocodb-projecten-taken.json')->table('Projecten');
		$this->assertSame(['Naam', 'Budget'], array_keys(self::types($projecten->columns)));
		$this->assertSame(800, $projecten->rows['2']['Budget']);

		$airtable = (new AirtableBaseReader())->read(self::FIXTURES.'airtable-projecten-taken.json')->table('Projecten');
		$this->assertSame(['Naam', 'Budget'], array_keys(self::types($airtable->columns)));
	}

	public function testNocoDbMultiSelectAndEmptyCellsReadAsNeutralValues(): void {
		$taken = (new NocoDbBaseReader())->read(self::FIXTURES.'nocodb-projecten-taken.json')->table('Taken');

		$this->assertSame(BaseColumn::TYPE_LIST, self::types($taken->columns)['Labels']);
		$this->assertSame(['buiten', 'zwaar'], $taken->rows['1']['Labels']);
		$this->assertNull($taken->rows['3']['Labels']);
		$this->assertFalse($taken->rows['3']['Afgerond']);
		$this->assertSame(['99'], $taken->rows['3']['Project']);
	}

	public function testAnAirtableCellLeftOutIsEmptyAndAnUncheckedBoxIsFalse(): void {
		$taken = (new AirtableBaseReader())->read(self::FIXTURES.'airtable-projecten-taken.json')->table('Taken');

		$this->assertNull($taken->rows['recT3']['Status']);
		$this->assertNull($taken->rows['recT2']['Deadline']);
		$this->assertTrue($taken->rows['recT2']['Afgerond']);
		$this->assertFalse($taken->rows['recT3']['Afgerond']);
	}

	#[DataProvider('readers')]
	public function testRecordViewsAreReadAndFormsLeftOut(BaseSetReaderInterface $reader, string $fixture, string $project, string $task): void {
		$set = $reader->read(self::FIXTURES.$fixture);

		$this->assertSame(['Alle taken', 'Per status'], $set->table('Taken')->views);
		$this->assertSame([], $set->table('Projecten')->views);
	}

	public function testAMissingFileIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('cannot be read');
		(new NocoDbBaseReader())->read('/nonexistent/base.zip');
	}

	/**
	 * @param array<int, BaseColumn> $columns
	 *
	 * @return array<string, string>
	 */
	private static function types(array $columns): array {
		$types = [];
		foreach ($columns as $column) {
			$types[$column->name] = $column->type;
		}

		return $types;
	}
}
