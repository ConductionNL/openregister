<?php

/**
 * BaseImportFiles writes a base's attachments as scanned files on the objects the rows became.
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectFileWriterInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\UploadMalwareCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\UrlFileFetchInterface;
use OCA\OpenRegister\Service\Import\BaseColumn;
use OCA\OpenRegister\Service\Import\BaseImportFiles;
use OCA\OpenRegister\Service\Import\BaseTable;
use OCP\Files\File;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use ZipArchive;

/**
 * Attachments become files through the scanned path (REQ-WBB-001).
 */
final class BaseImportFilesTest extends TestCase {

	/** @var list<array{uuid: string, name: string, content: string}> */
	private array $written = [];

	/** @var list<string> */
	private array $fetched = [];

	/** @var list<array{0: int, 1: array<string, mixed>}> */
	private array $recorded = [];

	/** @var list<string> */
	private array $temp = [];

	protected function tearDown(): void {
		foreach ($this->temp as $path) {
			@unlink($path);
		}
	}

	/**
	 * An attachment the archive holds is scanned, written into its object's folder, and its scan verdict is kept.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#scenario-attachments-in-a-base-become-files-on-the-imported-objects
	 *
	 * @return void
	 */
	public function testAFileTheArchiveHoldsIsScannedWrittenOnItsObjectAndItsVerdictKept(): void {
		$archive = $this->archive(['export/files/Zx81_abc.pdf' => '%PDF-1.7 begroting']);
		$table   = $this->table([['name' => 'begroting.pdf', 'size' => 18, 'mime' => 'application/pdf', 'url' => '', 'entry' => 'Zx81_abc.pdf']]);

		$outcome = $this->files()->attach(table: $table, uuids: ['1' => 'uuid-1'], exportPath: $archive);

		$this->assertSame(['files' => 1, 'bytes' => 18, 'skipped' => []], $outcome);
		$this->assertSame([['uuid' => 'uuid-1', 'name' => 'begroting.pdf', 'content' => '%PDF-1.7 begroting']], $this->written);
		$this->assertSame([], $this->fetched);
		$this->assertSame([[77, ['verdict' => 'clean']]], $this->recorded);
	}

	public function testAFileOnlyAtAnAddressIsFetchedThroughTheUrlFetcher(): void {
		$table = $this->table([['name' => 'plan.pdf', 'size' => 0, 'mime' => '', 'url' => 'https://dl.example.org/plan.pdf', 'entry' => '']]);

		$outcome = $this->files()->attach(table: $table, uuids: ['1' => 'uuid-1'], exportPath: '/nonexistent');

		$this->assertSame(1, $outcome['files']);
		$this->assertSame(['https://dl.example.org/plan.pdf'], $this->fetched);
		$this->assertSame('bytes of https://dl.example.org/plan.pdf', $this->written[0]['content']);
	}

	/**
	 * An attachment larger than 100 MB is skipped and named, without being read, and the next one is still written.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#scenario-attachments-in-a-base-become-files-on-the-imported-objects
	 *
	 * @return void
	 */
	public function testAFileDeclaredTooLargeIsSkippedWithoutReadingIt(): void {
		$table = $this->table([
			['name' => 'film.mp4', 'size' => BaseImportFiles::MAX_BYTES + 1, 'mime' => 'video/mp4', 'url' => 'https://dl.example.org/film.mp4', 'entry' => ''],
			['name' => 'plan.pdf', 'size' => 10, 'mime' => '', 'url' => 'https://dl.example.org/plan.pdf', 'entry' => ''],
		]);

		$outcome = $this->files()->attach(table: $table, uuids: ['1' => 'uuid-1'], exportPath: '');

		$this->assertSame(1, $outcome['files']);
		$skipped = array_diff_key($outcome['skipped'][0], ['message' => true]);
		$this->assertSame(['row' => '1', 'file' => 'film.mp4', 'reason' => BaseImportFiles::TOO_LARGE], $skipped);
		$this->assertSame(['https://dl.example.org/plan.pdf'], $this->fetched);
	}

	/**
	 * An attachment the scan refuses is skipped and named, and the next one is still written.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#scenario-attachments-in-a-base-become-files-on-the-imported-objects
	 *
	 * @return void
	 */
	public function testAFileTheScanRefusesIsSkippedAndTheNextOneStillWritten(): void {
		$table = $this->table([
			['name' => 'eicar.com', 'size' => 0, 'mime' => '', 'url' => 'https://dl.example.org/eicar.com', 'entry' => ''],
			['name' => 'plan.pdf', 'size' => 0, 'mime' => '', 'url' => 'https://dl.example.org/plan.pdf', 'entry' => ''],
		]);

		$outcome = $this->files()->attach(table: $table, uuids: ['1' => 'uuid-1'], exportPath: '');

		$this->assertSame(1, $outcome['files']);
		$this->assertSame(BaseImportFiles::NOT_WRITTEN, $outcome['skipped'][0]['reason']);
		$this->assertSame('Infected: Eicar-Signature', $outcome['skipped'][0]['message']);
		$this->assertSame(['plan.pdf'], array_column($this->written, 'name'));
	}

	public function testWithoutAMalwareScannerNoFileIsWritten(): void {
		$table = $this->table([['name' => 'plan.pdf', 'size' => 0, 'mime' => '', 'url' => 'https://dl.example.org/plan.pdf', 'entry' => '']]);

		$outcome = $this->files(scanner: false)->attach(table: $table, uuids: ['1' => 'uuid-1'], exportPath: '');

		$this->assertSame(0, $outcome['files']);
		$this->assertSame(BaseImportFiles::NOT_WRITTEN, $outcome['skipped'][0]['reason']);
		$this->assertSame([], $this->written);
	}

	public function testOnlyTheRowsGivenGetTheirFiles(): void {
		$table = $this->table(
			[['name' => 'a.pdf', 'size' => 0, 'mime' => '', 'url' => 'https://dl.example.org/a.pdf', 'entry' => '']],
			[['name' => 'b.pdf', 'size' => 0, 'mime' => '', 'url' => 'https://dl.example.org/b.pdf', 'entry' => '']]
		);

		$this->files()->attach(table: $table, uuids: ['2' => 'uuid-2'], exportPath: '');

		$this->assertSame([['uuid' => 'uuid-2', 'name' => 'b.pdf', 'content' => 'bytes of https://dl.example.org/b.pdf']], $this->written);
	}

	public function testTheDeclaredAttachmentsAreCountedAndSummed(): void {
		$table = $this->table(
			[
				['name' => 'a.pdf', 'size' => 100, 'mime' => '', 'url' => 'u', 'entry' => ''],
				['name' => 'b.pdf', 'size' => 50, 'mime' => '', 'url' => 'u', 'entry' => ''],
			],
			null
		);

		$this->assertSame(['count' => 2, 'bytes' => 150], BaseImportFiles::declared(table: $table));
		$this->assertSame(['count' => 0, 'bytes' => 0], BaseImportFiles::declared(table: new BaseTable(name: 'Leeg', columns: [], rows: [])));
	}

	public function testATableWithoutAnAttachmentColumnAttachesNothing(): void {
		$table = new BaseTable(name: 'Leeg', columns: [new BaseColumn(name: 'Naam', type: BaseColumn::TYPE_STRING)], rows: ['1' => ['Naam' => 'x']]);

		$this->assertSame(['files' => 0, 'bytes' => 0, 'skipped' => []], $this->files()->attach(table: $table, uuids: ['1' => 'uuid-1'], exportPath: ''));
		$this->assertSame([], $this->written);
	}

	public function testAnArchiveEntryThatCannotBeReadFallsBackToItsAddress(): void {
		$path = (string) tempnam(sys_get_temp_dir(), 'base-files');
		$zip  = new ZipArchive();
		$zip->open($path, ZipArchive::OVERWRITE);
		$zip->addFromString('export/files/plan.pdf', '%PDF-1.7 versleuteld');
		if ($zip->setEncryptionName('export/files/plan.pdf', ZipArchive::EM_AES_256, 'geheim') === false) {
			$this->markTestSkipped('libzip without AES encryption support.');
		}

		$zip->close();
		$this->temp[] = $path;
		$table = $this->table([['name' => 'plan.pdf', 'size' => 0, 'mime' => '', 'url' => 'https://dl.example.org/plan.pdf', 'entry' => 'plan.pdf']]);

		$outcome = $this->files()->attach(table: $table, uuids: ['1' => 'uuid-1'], exportPath: $path);

		$this->assertSame(1, $outcome['files']);
		$this->assertSame(['https://dl.example.org/plan.pdf'], $this->fetched);
		$this->assertSame('bytes of https://dl.example.org/plan.pdf', $this->written[0]['content']);
	}

	public function testAFileMissingFromTheArchiveWithoutAnAddressIsSkipped(): void {
		$archive = $this->archive(['export/files/other.pdf' => 'x']);
		$table   = $this->table([['name' => 'weg.pdf', 'size' => 0, 'mime' => '', 'url' => '', 'entry' => 'weg.pdf']]);

		$outcome = $this->files()->attach(table: $table, uuids: ['1' => 'uuid-1'], exportPath: $archive);

		$this->assertSame(0, $outcome['files']);
		$this->assertSame(
			['row' => '1', 'file' => 'weg.pdf', 'reason' => BaseImportFiles::NOT_WRITTEN, 'message' => 'The export holds no copy of this file and names no address to fetch it from.'],
			$outcome['skipped'][0]
		);
		$this->assertSame([], $this->fetched);
	}

	/**
	 * A table of two rows with an attachment column.
	 *
	 * @param list<array<string, mixed>>|null $first  The first row's attachments.
	 * @param list<array<string, mixed>>|null $second The second row's attachments.
	 *
	 * @return BaseTable
	 */
	private function table(?array $first, ?array $second=null): BaseTable {
		return new BaseTable(
			name: 'Projecten',
			columns: [
				new BaseColumn(name: 'Naam', type: BaseColumn::TYPE_STRING, primary: true),
				new BaseColumn(name: 'Bijlagen', type: BaseColumn::TYPE_FILE),
			],
			rows: ['1' => ['Naam' => 'Riolering', 'Bijlagen' => $first], '2' => ['Naam' => 'Speeltuin', 'Bijlagen' => $second]]
		);
	}

	private function files(bool $scanner=true): BaseImportFiles {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('findSilent')->willReturnCallback(
			static function (string $id): ObjectEntity {
				$object = new ObjectEntity();
				$object->setUuid($id);
				return $object;
			}
		);

		$writer = $this->createMock(ObjectFileWriterInterface::class);
		$writer->method('writeObjectFile')->willReturnCallback(
			function (ObjectEntity $object, string $fileName, string $content): File {
				$this->written[] = ['uuid' => (string) $object->getUuid(), 'name' => $fileName, 'content' => $content];
				$file = $this->createMock(File::class);
				$file->method('getId')->willReturn(77);
				return $file;
			}
		);

		$fetcher = $this->createMock(UrlFileFetchInterface::class);
		$fetcher->method('fetch')->willReturnCallback(
			function (string $url): string {
				$this->fetched[] = $url;
				return 'bytes of '.$url;
			}
		);

		$check = null;
		if ($scanner === true) {
			$check = $this->createMock(UploadMalwareCheckInterface::class);
			$check->method('scanBytes')->willReturnCallback(
				static function (string $fileName): array {
					if ($fileName === 'eicar.com') {
						throw new RuntimeException('Infected: Eicar-Signature');
					}

					return ['verdict' => 'clean'];
				}
			);
			$check->method('record')->willReturnCallback(
				function (int $fileId, array $verdict): bool {
					$this->recorded[] = [$fileId, $verdict];
					return true;
				}
			);
		}

		return new BaseImportFiles(objects: $objects, files: $writer, fetcher: $fetcher, malwareCheck: $check);
	}

	/**
	 * A zip archive holding these entries.
	 *
	 * @param array<string, string> $entries The bytes by entry name.
	 *
	 * @return string The path.
	 */
	private function archive(array $entries): string {
		$path = (string) tempnam(sys_get_temp_dir(), 'base-files');
		$zip  = new ZipArchive();
		$zip->open($path, ZipArchive::OVERWRITE);
		$zip->addFromString('export.json', '[]');
		foreach ($entries as $name => $bytes) {
			$zip->addFromString($name, $bytes);
		}

		$zip->close();
		$this->temp[] = $path;
		return $path;
	}

	public function testAFileTheArchiveDoesNotHoldIsFetchedFromItsAddress(): void {
		$archive = $this->archive(['export/files/other.pdf' => 'x', 'export/weg.pdf/' => '']);
		$table   = $this->table([['name' => 'weg.pdf', 'size' => 0, 'mime' => '', 'url' => 'https://dl.example.org/weg.pdf', 'entry' => 'weg.pdf']]);

		$outcome = $this->files()->attach(table: $table, uuids: ['1' => 'uuid-1'], exportPath: $archive);

		$this->assertSame(1, $outcome['files']);
		$this->assertSame(['https://dl.example.org/weg.pdf'], $this->fetched);
	}

	public function testFilesOfSeveralRowsAndColumnsAreTalliedInRowOrder(): void {
		$table = new BaseTable(
			name: 'Projecten',
			columns: [
				new BaseColumn(name: 'A', type: BaseColumn::TYPE_FILE),
				new BaseColumn(name: 'B', type: BaseColumn::TYPE_FILE),
			],
			rows: [
				'1' => ['A' => [['name' => 'a1', 'size' => 0, 'mime' => '', 'url' => 'https://dl.example.org/a1', 'entry' => '']], 'B' => [['name' => 'b1', 'size' => 0, 'mime' => '', 'url' => 'https://dl.example.org/b1', 'entry' => '']]],
				'2' => ['A' => [['name' => 'a2', 'size' => 0, 'mime' => '', 'url' => '', 'entry' => '']]],
			]
		);

		$outcome = $this->files()->attach(table: $table, uuids: ['2' => 'uuid-2', '1' => 'uuid-1', '3' => 'uuid-3'], exportPath: '');

		$this->assertSame(2, $outcome['files']);
		$this->assertSame(['https://dl.example.org/a1', 'https://dl.example.org/b1'], $this->fetched);
		$this->assertSame(['uuid-1', 'uuid-1'], array_column($this->written, 'uuid'));
		$this->assertSame([['row' => '2', 'file' => 'a2']], array_map(static fn (array $skip): array => ['row' => $skip['row'], 'file' => $skip['file']], $outcome['skipped']));
	}
}
