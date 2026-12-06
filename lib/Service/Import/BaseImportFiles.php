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
		$columns = array_filter($table->columns, static fn (BaseColumn $column): bool => $column->type === BaseColumn::TYPE_FILE);
		if ($columns === [] || $uuids === []) {
			return $outcome;
		}

		$archive = $this->archive(path: $exportPath);
		try {
			foreach ($uuids as $rowId => $uuid) {
				foreach ($columns as $column) {
					$cell = ($table->rows[(string) $rowId][$column->name] ?? null);
					foreach (BaseAttachments::listOf(cell: $cell) as $file) {
						$written = $this->writeOne(file: $file, uuid: $uuid, archive: $archive);
						if (is_int($written) === true) {
							$outcome['files']++;
							$outcome['bytes'] += $written;
							continue;
						}

						$outcome['skipped'][] = ['row' => (string) $rowId, 'file' => $file['name']] + $written;
					}
				}
			}
		} finally {
			$archive?->close();
		}

		return $outcome;
	}//end attach()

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
		$declared = ['count' => 0, 'bytes' => 0];
		foreach ($table->columns as $column) {
			if ($column->type !== BaseColumn::TYPE_FILE) {
				continue;
			}

			foreach ($table->rows as $values) {
				foreach (BaseAttachments::listOf(cell: ($values[$column->name] ?? null)) as $file) {
					$declared['count']++;
					$declared['bytes'] += $file['size'];
				}
			}
		}

		return $declared;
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
			return ['reason' => self::TOO_LARGE, 'message' => 'The file is larger than '.self::MAX_BYTES.' bytes.'];
		}

		try {
			$bytes = $this->bytes(file: $file, archive: $archive);
			if (strlen($bytes) > self::MAX_BYTES) {
				return ['reason' => self::TOO_LARGE, 'message' => 'The file is larger than '.self::MAX_BYTES.' bytes.'];
			}

			if ($this->malwareCheck === null) {
				throw new RuntimeException('No malware scanner is available, so no file is accepted.');
			}

			$verdict = $this->malwareCheck->scanBytes(fileName: $file['name'], bytes: $bytes);
			$object  = $this->objects->findSilent(id: $uuid, _rbac: false, _multitenancy: false);
			$stored  = $this->files->writeObjectFile(object: $object, fileName: $file['name'], content: $bytes);
			$this->malwareCheck->record(fileId: (int) $stored->getId(), verdict: $verdict);
		} catch (Throwable $error) {
			return ['reason' => self::NOT_WRITTEN, 'message' => $error->getMessage()];
		}

		return strlen($bytes);
	}//end writeOne()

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
		if ($file['entry'] !== '' && $archive !== null) {
			$bytes = $this->entry(archive: $archive, name: $file['entry']);
			if ($bytes !== null) {
				return $bytes;
			}
		}

		if ($file['url'] !== '') {
			return $this->fetcher->fetch(url: $file['url'], maxBytes: self::MAX_BYTES);
		}

		throw new RuntimeException('The export holds no copy of this file and names no address to fetch it from.');
	}//end bytes()

	/**
	 * An archive entry by name, found at any depth (an export keeps files under a folder of its own).
	 *
	 * @param ZipArchive $archive The archive.
	 * @param string     $name    The entry's file name.
	 *
	 * @return string|null The bytes, or null when the archive does not hold it.
	 */
	private function entry(ZipArchive $archive, string $name): ?string {
		$name = basename($name);
		for ($index = 0; $index < $archive->numFiles; $index++) {
			$path = (string) $archive->getNameIndex($index);
			if (str_ends_with($path, '/') === false && basename($path) === $name) {
				$bytes = $archive->getFromIndex($index);
				if ($bytes === false) {
					return null;
				}

				return $bytes;
			}
		}

		return null;
	}//end entry()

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
