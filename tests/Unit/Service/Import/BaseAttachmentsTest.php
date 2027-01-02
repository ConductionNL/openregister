<?php

/**
 * Each base reader keeps an attachment cell as files: name, size, type, address and archive entry.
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

use OCA\OpenRegister\Service\Import\AirtableBaseReader;
use OCA\OpenRegister\Service\Import\BaseAttachments;
use OCA\OpenRegister\Service\Import\BaseColumn;
use OCA\OpenRegister\Service\Import\BaseImportPass;
use OCA\OpenRegister\Service\Import\BaseImportWriteMode;
use OCA\OpenRegister\Service\Import\BaseImportTarget;
use OCA\OpenRegister\Service\Import\BaserowBaseReader;
use OCA\OpenRegister\Service\Import\BaseSchemaProposer;
use OCA\OpenRegister\Service\Import\BaseSet;
use OCA\OpenRegister\Service\Import\BaseTable;
use OCA\OpenRegister\Service\Import\NocoDbBaseReader;
use PHPUnit\Framework\TestCase;

/**
 * Attachments in a base are read as files (REQ-WBB-001).
 */
final class BaseAttachmentsTest extends TestCase {

	private const FIXTURES = __DIR__.'/../../../Fixtures/import/';

	/** @var list<string> */
	private array $temp = [];

	protected function tearDown(): void {
		foreach ($this->temp as $path) {
			@unlink($path);
		}
	}

	public function testAnAirtableAttachmentFieldReadsAsFilesWithTheirSize(): void {
		$document = $this->fixture('airtable-projecten-taken.json');
		$document['tables'][0]['fields'][] = ['id' => 'fldBijlagen', 'name' => 'Bijlagen', 'type' => 'multipleAttachments'];
		$document['tables'][0]['records'][0]['fields']['Bijlagen'] = [
			[
				'id'       => 'att1',
				'url'      => 'https://dl.airtableusercontent.com/v3/u/plan.pdf',
				'filename' => 'plan.pdf',
				'size'     => 2048,
				'type'     => 'application/pdf',
			],
		];

		$table = (new AirtableBaseReader())->read($this->written($document))->table('Projecten');

		$this->assertSame(BaseColumn::TYPE_FILE, $this->column($table->columns, 'Bijlagen')->type);
		$this->assertSame(
			[['name' => 'plan.pdf', 'size' => 2048, 'mime' => 'application/pdf', 'url' => 'https://dl.airtableusercontent.com/v3/u/plan.pdf', 'entry' => '']],
			$table->rows['recP1']['Bijlagen']
		);
		$this->assertNull($table->rows['recP2']['Bijlagen']);
	}

	public function testANocoDbAttachmentCellStoredAsJsonTextReadsAsFiles(): void {
		$document = $this->fixture('nocodb-projecten-taken.json');
		$document['tables'][0]['columns'][] = ['id' => 'cP9', 'title' => 'Bijlagen', 'uidt' => 'Attachment'];
		$document['tables'][0]['records'][0]['Bijlagen'] = json_encode(
			[['url' => 'https://noco.example.org/download/foto.jpg', 'title' => 'foto.jpg', 'mimetype' => 'image/jpeg', 'size' => 500]]
		);

		$table = (new NocoDbBaseReader())->read($this->written($document))->table('Projecten');

		$this->assertSame(BaseColumn::TYPE_FILE, $this->column($table->columns, 'Bijlagen')->type);
		$this->assertSame('foto.jpg', $table->rows['1']['Bijlagen'][0]['name']);
		$this->assertSame(500, $table->rows['1']['Bijlagen'][0]['size']);
	}

	public function testABaserowFileCellKeepsTheNamePeopleSawAndTheArchiveEntry(): void {
		$document = $this->fixture('baserow-projecten-taken.json');
		$document[0]['tables'][0]['fields'][] = ['id' => 109, 'type' => 'file', 'name' => 'Bijlagen', 'order' => 9, 'primary' => false];
		$document[0]['tables'][0]['rows'][0]['field_109'] = [
			['name' => 'Zx81_abc.pdf', 'visible_name' => 'begroting.pdf', 'size' => 4096, 'mime_type' => 'application/pdf'],
		];

		$table = (new BaserowBaseReader())->read($this->written($document))->table('Projecten');

		$this->assertSame(
			[['name' => 'begroting.pdf', 'size' => 4096, 'mime' => 'application/pdf', 'url' => '', 'entry' => 'Zx81_abc.pdf']],
			$table->rows['1']['Bijlagen']
		);
	}

	public function testAFileWithNoAddressAndNoEntryIsLeftOutAndAMissingNameFallsBack(): void {
		$files = BaseAttachments::fromCell(
			raw: [['title' => 'zonder.pdf'], ['url' => 'https://example.org/files/kaart.png'], 'not a file'],
			keys: ['name' => 'title', 'url' => 'url']
		);

		$this->assertSame(['kaart.png'], array_column($files, 'name'));
	}

	public function testACellThatIsNoListOfFilesHoldsNone(): void {
		$this->assertSame([], BaseAttachments::fromCell(raw: 'not json', keys: ['name' => 'title', 'url' => 'url']));
		$this->assertSame([], BaseAttachments::fromCell(raw: 42, keys: ['name' => 'title', 'url' => 'url']));
	}

	public function testAFieldThatIsNotTextReadsAsEmpty(): void {
		$files = BaseAttachments::fromCell(
			raw: [['title' => 'kaart.png', 'url' => 'https://example.org/kaart.png', 'mimetype' => ['image/png']]],
			keys: ['name' => 'title', 'url' => 'url', 'mime' => 'mimetype']
		);

		$this->assertSame('', $files[0]['mime']);
		$this->assertSame('kaart.png', $files[0]['name']);
	}

	public function testTheObjectKeepsTheFileNamesAndTheSchemaAListOfThem(): void {
		$document = $this->fixture('baserow-projecten-taken.json');
		$document[0]['tables'][0]['fields'][] = ['id' => 109, 'type' => 'file', 'name' => 'Bijlagen', 'order' => 9, 'primary' => false];
		$document[0]['tables'][0]['rows'][0]['field_109'] = [['name' => 'a_1.pdf', 'visible_name' => 'a.pdf', 'size' => 1]];
		$set      = (new BaserowBaseReader())->read($this->written($document));
		$proposal = (new BaseSchemaProposer())->propose($set);

		$property = $proposal['schemas']['Projecten']['properties']['bijlagen'];
		$this->assertSame(['type' => 'array', 'items' => ['type' => 'string']], array_diff_key($property, ['title' => true]));

		$pass = new BaseImportPass(
			set: $set,
			proposal: $proposal,
			target: new BaseImportTarget(registerId: 1, schemaIds: ['Projecten' => 2, 'Taken' => 3]),
			mode: new BaseImportWriteMode(policy: 'upsert', user: null)
		);
		$rows = $pass->rowsOf(table: 'Projecten', withDeferred: false);
		$this->assertSame(['a.pdf'], $rows[0]['bijlagen']);
		$this->assertSame([], $rows[1]['bijlagen']);
	}

	public function testDeclaredInCountsTheFilesAndBytesOfEveryFileColumnOnly(): void {
		$file  = static fn (string $name, int $size): array => ['name' => $name, 'size' => $size, 'mime' => 'application/pdf', 'url' => 'https://example.org/'.$name, 'entry' => ''];
		$table = new BaseTable(
			name: 'Projecten',
			columns: [
				new BaseColumn(name: 'Naam', type: BaseColumn::TYPE_STRING),
				new BaseColumn(name: 'Bijlagen', type: BaseColumn::TYPE_FILE),
				new BaseColumn(name: 'Foto', type: BaseColumn::TYPE_FILE),
			],
			rows: [
				'1' => ['Naam' => [$file('not-a-file-column.pdf', 999)], 'Bijlagen' => [$file('a.pdf', 10), $file('b.pdf', 20)], 'Foto' => [$file('c.png', 5)]],
				'2' => ['Naam' => 'Tweede', 'Bijlagen' => [['name' => 'no-url.pdf', 'size' => 7]], 'Foto' => 'not a list'],
				'3' => ['Naam' => 'Derde'],
			]
		);

		$this->assertSame(['count' => 3, 'bytes' => 35], BaseAttachments::declaredIn(table: $table));
		$this->assertSame(['count' => 0, 'bytes' => 0], BaseAttachments::declaredIn(table: new BaseTable(name: 'Leeg', columns: [], rows: ['1' => []])));
	}

	/**
	 * The column of that name.
	 *
	 * @param array<int, BaseColumn> $columns The columns.
	 * @param string                 $name    The name.
	 *
	 * @return BaseColumn
	 */
	private function column(array $columns, string $name): BaseColumn {
		foreach ($columns as $column) {
			if ($column->name === $name) {
				return $column;
			}
		}

		$this->fail('No column '.$name);
	}

	/**
	 * A fixture as an array.
	 *
	 * @param string $name The fixture file.
	 *
	 * @return array<mixed>
	 */
	private function fixture(string $name): array {
		return json_decode((string) file_get_contents(self::FIXTURES.$name), true, 512, JSON_THROW_ON_ERROR);
	}

	/**
	 * The document written to a temporary file.
	 *
	 * @param array<mixed> $document The document.
	 *
	 * @return string The path.
	 */
	private function written(array $document): string {
		$path = (string) tempnam(sys_get_temp_dir(), 'base-attachments');
		file_put_contents($path, json_encode($document, JSON_THROW_ON_ERROR));
		$this->temp[] = $path;
		return $path;
	}
}
