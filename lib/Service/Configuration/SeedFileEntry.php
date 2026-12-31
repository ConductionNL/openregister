<?php

/**
 * SeedFileEntry: the report entry of one file of a seed run.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Configuration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Configuration;

/**
 * Builds the entry {@see SeedReport} holds for one file: its status, the
 * imported, skipped and failed counts per entity kind, and every failure named.
 *
 * The counts come from the import's result, never from what the file held.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class SeedFileEntry {

	/**
	 * A file the import wrote from.
	 */
	public const FILE_IMPORTED = 'imported';

	/**
	 * A file whose content the import already holds.
	 */
	public const FILE_UNCHANGED = 'unchanged';

	/**
	 * A file refused before it was read: outside the directory or too large.
	 */
	public const FILE_REFUSED = 'refused';

	/**
	 * A file whose import failed as a whole, or partly.
	 */
	public const FILE_FAILED = 'failed';

	/**
	 * The entity kinds a file reports on.
	 */
	public const KINDS = ['registers', 'schemas', 'objects'];

	/**
	 * The file entry for an import result.
	 *
	 * @param string               $file   The file name.
	 * @param array<string, mixed> $result What the import returned.
	 *
	 * @return array<string, mixed> The file entry.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public static function fromResult(string $file, array $result): array {
		$counts = self::countsFromResult(result: $result);

		return [
			'file'     => $file,
			'status'   => self::fileStatus(counts: $counts),
			'counts'   => $counts,
			'failures' => self::failuresFromResult(file: $file, result: $result),
		];
	}//end fromResult()

	/**
	 * The failures an import result names: each rejected schema and object, and
	 * one line for the registers it skipped.
	 *
	 * @param string               $file   The file name.
	 * @param array<string, mixed> $result What the import returned.
	 *
	 * @return array<int, array<string, string>> The failure entries.
	 */
	private static function failuresFromResult(string $file, array $result): array {
		return array_merge(
			self::failedSchemas(file: $file, result: $result),
			self::failedObjects(file: $file, result: $result),
			self::skippedRegisters(file: $file, result: $result)
		);
	}//end failuresFromResult()

	/**
	 * The failures of the schemas an import rejected.
	 *
	 * @param string               $file   The seed file.
	 * @param array<string, mixed> $result The import result.
	 *
	 * @return array<int, array<string, string>> The failures.
	 */
	private static function failedSchemas(string $file, array $result): array {
		$failures = [];
		foreach (($result['failed']['schemas'] ?? []) as $schema) {
			// A schema rejected for lacking a slug is named by its key in the file.
			$name = (string)($schema['slug'] ?? '');
			if ($name === '') {
				$name = (string)($schema['key'] ?? '');
			}

			$failures[] = self::failure(file: $file, what: ['entity' => 'schema', 'slug' => $name, 'reason' => (string)($schema['error'] ?? '')]);
		}

		return $failures;
	}//end failedSchemas()

	/**
	 * The failures of the objects an import rejected.
	 *
	 * @param string               $file   The seed file.
	 * @param array<string, mixed> $result The import result.
	 *
	 * @return array<int, array<string, string>> The failures.
	 */
	private static function failedObjects(string $file, array $result): array {
		$failures = [];
		foreach (($result['failed']['objects'] ?? []) as $object) {
			$failures[] = self::failure(
				file: $file,
				what: ['entity' => 'object', 'slug' => (string)($object['slug'] ?? ''), 'reason' => (string)($object['error'] ?? '')]
			);
		}

		return $failures;
	}//end failedObjects()

	/**
	 * The one failure naming the registers an import skipped, or none.
	 *
	 * @param string               $file   The seed file.
	 * @param array<string, mixed> $result The import result.
	 *
	 * @return array<int, array<string, string>> The failures.
	 */
	private static function skippedRegisters(string $file, array $result): array {
		$failedRegisters = (int)($result['skipped']['registers'] ?? 0);
		if ($failedRegisters <= 0) {
			return [];
		}

		return [
			self::failure(
				file: $file,
				what: [
					'entity' => 'register',
					'slug'   => '',
					'reason' => $failedRegisters . ' register(s) could not be imported; the log names them',
				]
			),
		];
	}//end skippedRegisters()

	/**
	 * The imported, skipped and failed counts per entity of an import result.
	 *
	 * @param array<string, mixed> $result What the import returned.
	 *
	 * @return array<string, array{imported: int, skipped: int, failed: int}> The counts.
	 */
	private static function countsFromResult(array $result): array {
		$failedRegisters = (int)($result['skipped']['registers'] ?? 0);
		$failedSchemas   = max(count($result['failed']['schemas'] ?? []), (int)($result['skipped']['schemas'] ?? 0));
		$failedObjects   = count($result['failed']['objects'] ?? []);
		$skippedObjects  = (int)($result['unchanged']['objects'] ?? 0) + max(0, (int)($result['skipped']['objects'] ?? 0) - $failedObjects);

		return [
			'registers' => ['imported' => count($result['registers'] ?? []), 'skipped' => 0, 'failed' => $failedRegisters],
			'schemas'   => ['imported' => count($result['schemas'] ?? []), 'skipped' => 0, 'failed' => $failedSchemas],
			'objects'   => ['imported' => count($result['objects'] ?? []), 'skipped' => $skippedObjects, 'failed' => $failedObjects],
		];
	}//end countsFromResult()

	/**
	 * The entry for a file refused before it was read.
	 *
	 * @param string $file   The file name.
	 * @param string $reason Why it was refused.
	 *
	 * @return array<string, mixed> The file entry.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public static function refused(string $file, string $reason): array {
		return [
			'file'     => $file,
			'status'   => self::FILE_REFUSED,
			'counts'   => self::zeroCounts(),
			'failures' => [self::failure(file: $file, what: ['entity' => 'file', 'slug' => '', 'reason' => $reason])],
		];
	}//end refused()

	/**
	 * The entry for a file whose import failed as a whole.
	 *
	 * @param string $file   The file name.
	 * @param string $reason Why it failed.
	 *
	 * @return array<string, mixed> The file entry.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public static function failed(string $file, string $reason): array {
		return [
			'file'     => $file,
			'status'   => self::FILE_FAILED,
			'counts'   => self::zeroCounts(),
			'failures' => [self::failure(file: $file, what: ['entity' => 'file', 'slug' => '', 'reason' => $reason])],
		];
	}//end failed()

	/**
	 * A file's status from its counts.
	 *
	 * @param array<string, array{imported: int, skipped: int, failed: int}> $counts The counts.
	 *
	 * @return string One of the FILE_ constants.
	 */
	private static function fileStatus(array $counts): string {
		$imported = 0;
		$failed   = 0;
		foreach ($counts as $count) {
			$imported += $count['imported'];
			$failed   += $count['failed'];
		}

		if ($failed > 0) {
			return self::FILE_FAILED;
		}

		if ($imported > 0) {
			return self::FILE_IMPORTED;
		}

		return self::FILE_UNCHANGED;
	}//end fileStatus()

	/**
	 * Counts of zero for every kind.
	 *
	 * @return array<string, array{imported: int, skipped: int, failed: int}>
	 */
	private static function zeroCounts(): array {
		$counts = [];
		foreach (self::KINDS as $kind) {
			$counts[$kind] = ['imported' => 0, 'skipped' => 0, 'failed' => 0];
		}

		return $counts;
	}//end zeroCounts()

	/**
	 * One named failure.
	 *
	 * @param string                                             $file The file.
	 * @param array{entity: string, slug: string, reason: string} $what The entity (`register`, `schema`,
	 *                                                                  `object` or `file`), its slug ('' when
	 *                                                                  it has none or is a file) and why it failed.
	 *
	 * @return array{file: string, entity: string, slug: string, reason: string}
	 */
	private static function failure(string $file, array $what): array {
		return ['file' => $file, 'entity' => $what['entity'], 'slug' => $what['slug'], 'reason' => $what['reason']];
	}//end failure()
}//end class
