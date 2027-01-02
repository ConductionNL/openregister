<?php

/**
 * BaseImportFiles: the attachments of an imported base table become files on its objects.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

use OCA\OpenRegister\Kernel\Contracts\ObjectFileWriterInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Objects\ObjectAccess;
use OCA\OpenRegister\Kernel\Contracts\UploadMalwareCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\UrlFileFetchInterface;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Writes the attachments of a table's rows as files on the objects those rows became.
 *
 * The rows themselves go through the bulk write, which stores no file, so this
 * runs after each table's commit, for the objects the import created. Every
 * file is read from the export archive when it holds it, else fetched from the
 * product's URL through the URL fetcher (which refuses internal addresses),
 * scanned as every upload is scanned, and written into the object's folder;
 * the verdict is kept on the file. A file larger than MAX_BYTES, one that
 * cannot be read, refused by the scan or not written is skipped and named in
 * the outcome; the rest of the table goes on.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
 */
class BaseImportFiles {

	/**
	 * The largest attachment that becomes a file, in bytes.
	 *
	 * @var int
	 */
	public const MAX_BYTES = 104857600;

	/**
	 * A skipped file was larger than MAX_BYTES.
	 *
	 * @var string
	 */
	public const TOO_LARGE = 'too-large';

	/**
	 * A skipped file could not be read, scanned or written.
	 *
	 * @var string
	 */
	public const NOT_WRITTEN = 'not-written';

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface        $objects      Finds the object a row became.
	 * @param ObjectFileWriterInterface        $files        Writes the file into the object's folder.
	 * @param UrlFileFetchInterface            $fetcher      Fetches an attachment the archive does not hold.
	 * @param UploadMalwareCheckInterface|null $malwareCheck Scans every file before the write; without it no file is written.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
		private readonly ObjectFileWriterInterface $files,
		private readonly UrlFileFetchInterface $fetcher,
		private readonly ?UploadMalwareCheckInterface $malwareCheck=null,
	) {
	}//end __construct()

	/**
	 * Write the attachments of a table's rows onto the objects they became.
	 *
	 * @param BaseTable             $table      The source table.
	 * @param array<string, string> $uuids      The uuid of each created object by source row id.
	 * @param string                $exportPath The staged export, read for files its archive holds.
	 *
	 * @return array{files: int, bytes: int, skipped: list<array{row: string, file: string, reason: string, message: string}>}
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	public function attach(BaseTable $table, array $uuids, string $exportPath): array {
		$outcome = ['files' => 0, 'bytes' => 0, 'skipped' => []];
		if ($uuids === [] || self::fileColumns(table: $table) === []) {
			return $outcome;
		}

		$archive = $this->archive(path: $exportPath);
		try {
			return $this->writeAll(attachments: self::attachments(table: $table, uuids: $uuids), archive: $archive);
		} finally {
			$archive?->close();
		}
	}//end attach()

	/**
	 * Write every attachment, counting what was written and listing what was skipped.
	 *
	 * @param iterable<array{row:string,uuid:string,file:array{name:string,size:int,mime:string,url:string,entry:string}}> $attachments The files.
	 * @param ZipArchive|null                                                                                              $archive     The archive.
	 *
	 * @return array{files: int, bytes: int, skipped: list<array{row: string, file: string, reason: string, message: string}>}
	 */
	private function writeAll(iterable $attachments, ?ZipArchive $archive): array {
		$outcome = ['files' => 0, 'bytes' => 0, 'skipped' => []];
		foreach ($attachments as $attachment) {
			$written = $this->writeOne(file: $attachment['file'], uuid: $attachment['uuid'], archive: $archive);
			if (is_int($written) === true) {
				$outcome['files']++;
				$outcome['bytes'] += $written;
				continue;
			}

			$outcome['skipped'][] = ['row' => $attachment['row'], 'file' => $attachment['file']['name']] + $written;
		}

		return $outcome;
	}//end writeAll()

	/**
	 * The attachment columns of a table.
	 *
	 * @param BaseTable $table The source table.
	 *
	 * @return array<int, BaseColumn>
	 */
	private static function fileColumns(BaseTable $table): array {
		return array_filter($table->columns, static fn (BaseColumn $column): bool => $column->type === BaseColumn::TYPE_FILE);
	}//end fileColumns()

	/**
	 * Every attachment of the given rows, row by row and column by column, with the object its row became.
	 *
	 * @param BaseTable             $table The source table.
	 * @param array<string, string> $uuids The uuid of each created object by source row id.
	 *
	 * @return iterable<array{row: string, uuid: string, file: array{name: string, size: int, mime: string, url: string, entry: string}}>
	 */
	private static function attachments(BaseTable $table, array $uuids): iterable {
		$columns = self::fileColumns(table: $table);
		foreach ($uuids as $rowId => $uuid) {
			$row = ($table->rows[(string) $rowId] ?? []);
			foreach ($columns as $column) {
				foreach (BaseAttachments::listOf(cell: ($row[$column->name] ?? null)) as $file) {
					yield ['row' => (string) $rowId, 'uuid' => $uuid, 'file' => $file];
				}
			}
		}
	}//end attachments()

	/**
	 * The attachments of a table: how many and how many bytes the export declares.
	 *
	 * @param BaseTable $table The source table.
	 *
	 * @return array{count: int, bytes: int}
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	public static function declared(BaseTable $table): array {
		return BaseAttachments::declaredIn(table: $table);
	}//end declared()

	/**
	 * Read, scan and write one attachment.
	 *
	 * @param array{name: string, size: int, mime: string, url: string, entry: string} $file    The attachment.
	 * @param string                                                                   $uuid    The object.
	 * @param ZipArchive|null                                                          $archive The export archive, when it is one.
	 *
	 * @return int|array{reason: string, message: string} The bytes written, or why the file was skipped.
	 */
	private function writeOne(array $file, string $uuid, ?ZipArchive $archive): int|array {
		if ($file['size'] > self::MAX_BYTES) {
			return self::tooLarge();
		}

		try {
			$bytes = $this->bytes(file: $file, archive: $archive);
			if (strlen($bytes) > self::MAX_BYTES) {
				return self::tooLarge();
			}

			$this->scanAndWrite(uuid: $uuid, upload: ['name' => $file['name'], 'bytes' => $bytes]);
		} catch (Throwable $error) {
			return ['reason' => self::NOT_WRITTEN, 'message' => $error->getMessage()];
		}

		return strlen($bytes);
	}//end writeOne()

	/**
	 * Scan one file's bytes, write them onto the object and record the scan verdict for the stored file.
	 *
	 * @param string                             $uuid   The object.
	 * @param array{name: string, bytes: string} $upload The file name and its content.
	 *
	 * @return void
	 */
	private function scanAndWrite(string $uuid, array $upload): void {
		$scanner = $this->scanner();
		$verdict = $scanner->scanBytes(fileName: $upload['name'], bytes: $upload['bytes']);
		$object  = $this->objects->findSilent(id: $uuid, access: ObjectAccess::Unscoped);
		$stored  = $this->files->writeObjectFile(object: $object, fileName: $upload['name'], content: $upload['bytes']);
		$scanner->record(fileId: (int) $stored->getId(), verdict: $verdict);
	}//end scanAndWrite()

	/**
	 * Why a file larger than MAX_BYTES was skipped.
	 *
	 * @return array{reason: string, message: string}
	 */
	private static function tooLarge(): array {
		return ['reason' => self::TOO_LARGE, 'message' => 'The file is larger than '.self::MAX_BYTES.' bytes.'];
	}//end tooLarge()

	/**
	 * The malware scanner every file passes before it is written.
	 *
	 * @return UploadMalwareCheckInterface
	 *
	 * @throws RuntimeException When none is available, so no file is accepted.
	 */
	private function scanner(): UploadMalwareCheckInterface {
		if ($this->malwareCheck === null) {
			throw new RuntimeException('No malware scanner is available, so no file is accepted.');
		}

		return $this->malwareCheck;
	}//end scanner()

	/**
	 * The bytes of an attachment: from the archive when it holds the entry, else from its URL.
	 *
	 * @param array{name: string, size: int, mime: string, url: string, entry: string} $file    The attachment.
	 * @param ZipArchive|null                                                          $archive The export archive.
	 *
	 * @return string
	 *
	 * @throws RuntimeException When neither holds it.
	 */
	private function bytes(array $file, ?ZipArchive $archive): string {
		$bytes = $this->fromArchive(file: $file, archive: $archive);
		if ($bytes !== null) {
			return $bytes;
		}

		if ($file['url'] !== '') {
			return $this->fetcher->fetch(url: $file['url'], maxBytes: self::MAX_BYTES);
		}

		throw new RuntimeException('The export holds no copy of this file and names no address to fetch it from.');
	}//end bytes()

	/**
	 * The bytes of an attachment the archive holds, or null when there is no archive, no entry or no such entry.
	 *
	 * @param array{name: string, size: int, mime: string, url: string, entry: string} $file    The attachment.
	 * @param ZipArchive|null                                                          $archive The export archive.
	 *
	 * @return string|null
	 */
	private function fromArchive(array $file, ZipArchive|null $archive): string|null {
		if ($file['entry'] === '' || $archive === null) {
			return null;
		}

		return $this->entry(archive: $archive, name: $file['entry']);
	}//end fromArchive()

	/**
	 * An archive entry by name, found at any depth (an export keeps files under a folder of its own).
	 *
	 * @param ZipArchive $archive The archive.
	 * @param string     $name    The entry's file name.
	 *
	 * @return string|null The bytes, or null when the archive does not hold it.
	 */
	private function entry(ZipArchive $archive, string $name): string|null {
		$index = self::indexOf(archive: $archive, name: basename($name));
		if ($index === null) {
			return null;
		}

		$bytes = $archive->getFromIndex($index);
		if ($bytes === false) {
			return null;
		}

		return $bytes;
	}//end entry()

	/**
	 * The index of the first file entry with this base name, at any depth.
	 *
	 * @param ZipArchive $archive The archive.
	 * @param string     $name    The base name.
	 *
	 * @return int|null The index, or null when the archive holds no such file.
	 */
	private static function indexOf(ZipArchive $archive, string $name): int|null {
		for ($index = 0; $index < $archive->numFiles; $index++) {
			$path = (string) $archive->getNameIndex($index);
			if (str_ends_with($path, '/') === false && basename($path) === $name) {
				return $index;
			}
		}

		return null;
	}//end indexOf()

	/**
	 * The export as an archive, or null when it is a single JSON document.
	 *
	 * @param string $path The staged export.
	 *
	 * @return ZipArchive|null
	 */
	private function archive(string $path): ?ZipArchive {
		$archive = new ZipArchive();
		if (is_file($path) === false || $archive->open($path, ZipArchive::RDONLY) !== true) {
			return null;
		}

		return $archive;
	}//end archive()
}//end class
