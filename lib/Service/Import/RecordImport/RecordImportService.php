<?php

/**
 * RecordImportService: writes a record file into a register through the streaming save.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import\RecordImport
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/widget-record-import/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import\RecordImport;

use Generator;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Object\SaveObject\StreamingSave;
use OCA\OpenRegister\Service\ObjectService;

/**
 * The write half of a record import.
 *
 * Rows are read lazily, renamed by the confirmed mapping and handed to
 * `ObjectService::saveObjectsStreaming()`, which clears the reference cache
 * at the start of the call, routes each row through the standard save and
 * records a failed row instead of failing the import. With an identifying
 * property, a row whose value matches exactly one existing object updates
 * it; a value that matches more than one is refused for that row, never
 * guessed. Without one, every row is created.
 *
 * A dry run takes the same path with the streaming save's dry-run mode on:
 * every row is prepared and checked by the save handler itself, and
 * classified as it would be, but nothing is written. It reads the same
 * identity matches, so it refuses the same ambiguous rows.
 *
 * Like the streaming bulk save, each row goes straight to the save handler,
 * past the per-row checks of the default bulk path: a route that exposes this
 * MUST be restricted to administrators, as `BulkController` restricts `stream`.
 *
 * @spec openspec/specs/widget-record-import/spec.md
 */
class RecordImportService {

	/**
	 * Reads the file. Stateless, so this class builds it itself.
	 *
	 * @var RecordFileReader
	 */
	private readonly RecordFileReader $reader;

	/**
	 * Constructor.
	 *
	 * @param ObjectService       $objects  The object service: the streaming save and the identity lookup.
	 * @param ImportProgress|null $progress Where the rows read are reported while an import runs.
	 */
	public function __construct(
		private readonly ObjectService $objects,
		private readonly ?ImportProgress $progress = null,
	) {
		$this->reader = new RecordFileReader();
	}//end __construct()

	/**
	 * Import a record file.
	 *
	 * @param RecordImportRequest $request The file, target and mapping.
	 *
	 * @return array{dryRun: bool, statement: string, createdCount: int, updatedCount: int, unchangedCount: int,
	 *     failedCount: int, created: list<string>, updated: list<string>, unchanged: list<string>,
	 *     failures: list<array{line: int|null, reason: string}>, referenceCacheHits: int, referenceCacheMisses: int,
	 *     durationSeconds: float|null}
	 *
	 * @spec openspec/specs/widget-record-import/spec.md
	 */
	public function import(RecordImportRequest $request): array {
		return $this->run(request: $request, dryRun: false);
	}//end import()

	/**
	 * What importing a record file would do, writing nothing.
	 *
	 * The same report as `import()`, with the counts meaning "would be":
	 * created, updated, unchanged and failed rows with each failure's line and
	 * reason. `created` is empty, because an object that was not created has no
	 * identifier yet; `updated` and `unchanged` name the existing objects.
	 *
	 * @param RecordImportRequest $request The file, target and mapping.
	 *
	 * @return array{dryRun: bool, statement: string, createdCount: int, updatedCount: int, unchangedCount: int,
	 *     failedCount: int, created: list<string>, updated: list<string>, unchanged: list<string>,
	 *     failures: list<array{line: int|null, reason: string}>, referenceCacheHits: int, referenceCacheMisses: int,
	 *     durationSeconds: float|null}
	 *
	 * @spec openspec/specs/widget-record-import/spec.md
	 */
	public function dryRun(RecordImportRequest $request): array {
		return $this->run(request: $request, dryRun: true);
	}//end dryRun()

	/**
	 * Stream the file's rows through the save, for real or as a dry run, and report the outcome.
	 *
	 * @param RecordImportRequest $request The file, target and mapping.
	 * @param bool                $dryRun  Whether nothing is written.
	 *
	 * @return array{dryRun: bool, statement: string, createdCount: int, updatedCount: int, unchangedCount: int,
	 *     failedCount: int, created: list<string>, updated: list<string>, unchanged: list<string>,
	 *     failures: list<array{line: int|null, reason: string}>, referenceCacheHits: int, referenceCacheMisses: int,
	 *     durationSeconds: float|null}
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The two public entry points name the mode.
	 *
	 * @spec openspec/specs/widget-record-import/spec.md
	 */
	private function run(RecordImportRequest $request, bool $dryRun): array {
		$tally  = new RecordImportTally(statement: $request->mapping->statement(), dryRun: $dryRun);
		$status = $this->objects->saveObjectsStreaming(
			save: new StreamingSave(
				register: $request->register,
				schema: $request->schema,
				rows: $this->objectRows(request: $request, tally: $tally),
				dryRun: $dryRun
			)
		);

		return $tally->report(status: $status);
	}//end run()

	/**
	 * The file's rows as object data, one at a time.
	 *
	 * Tells the tally the file line of each row handed to the save, so a
	 * failure names the line the user sees, and every row refused before it.
	 *
	 * @param RecordImportRequest $request The import.
	 * @param RecordImportTally   $tally   The run's bookkeeping.
	 *
	 * @return Generator<int, array<string, mixed>>
	 */
	private function objectRows(RecordImportRequest $request, RecordImportTally $tally): Generator {
		$read = 0;
		foreach ($this->reader->rows(path: $request->path, format: $request->format) as $row) {
			$read++;
			$this->tick(request: $request, rows: $read);
			$data = $this->rowData(request: $request, values: $row['values']);
			if (is_string($data) === true) {
				$tally->refuse(line: $row['line'], reason: $data);
				continue;
			}

			$tally->place(line: $row['line']);
			yield $data;
		}

		$this->reportFileRead(request: $request, rows: $read);
	}//end objectRows()

	/**
	 * One row as object data, renamed by the mapping and pointed at the one object its identifier matches.
	 *
	 * @param RecordImportRequest  $request The import.
	 * @param array<string, mixed> $values  The row's values by column.
	 *
	 * @return array<string, mixed>|string The object data, or why the row is refused.
	 */
	private function rowData(RecordImportRequest $request, array $values): array|string {
		$data       = $request->mapping->apply(values: $values);
		$identifier = $request->mapping->identifier;
		if ($identifier === null || isset($data[$identifier]) === false) {
			return $data;
		}

		$matches = $this->existing(request: $request, data: $data);
		if (count($matches) > 1) {
			return sprintf('More than one object has %s "%s"; this row is not imported.', $identifier, (string)$data[$identifier]);
		}

		if ($matches !== []) {
			$data['id'] = $matches[0];
		}

		return $data;
	}//end rowData()

	/**
	 * Report progress every `ImportProgress::EVERY` rows read.
	 *
	 * @param RecordImportRequest $request The import.
	 * @param int                 $rows    The rows read so far.
	 *
	 * @return void
	 */
	private function tick(RecordImportRequest $request, int $rows): void {
		if ($rows % ImportProgress::EVERY === 0) {
			$this->reportRowsRead(request: $request, rows: $rows);
		}
	}//end tick()

	/**
	 * Report the rows read so far, while the file is still being read.
	 *
	 * @param RecordImportRequest $request The import.
	 * @param int                 $rows    The rows read so far.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-30-widget-record-import/tasks.md#5.2
	 */
	private function reportRowsRead(RecordImportRequest $request, int $rows): void {
		if ($request->progressKey !== null) {
			$this->progress?->reading(key: $request->progressKey, rows: $rows);
		}
	}//end reportRowsRead()

	/**
	 * Report that the whole file has been read, with its row count.
	 *
	 * Both reports go out only when the import asked for progress and a reporter is wired.
	 *
	 * @param RecordImportRequest $request The import.
	 * @param int                 $rows    The rows read.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-30-widget-record-import/tasks.md#5.2
	 */
	private function reportFileRead(RecordImportRequest $request, int $rows): void {
		if ($request->progressKey !== null) {
			$this->progress?->finished(key: $request->progressKey, rows: $rows);
		}
	}//end reportFileRead()

	/**
	 * The uuids of the objects in the import's register and schema whose identifying property has the row's value.
	 *
	 * Two are enough to know the value is not unique.
	 *
	 * @param RecordImportRequest  $request The import; its mapping names the identifying property.
	 * @param array<string, mixed> $data    The row as object data, with a value for that property.
	 *
	 * @return list<string> The uuids.
	 */
	private function existing(RecordImportRequest $request, array $data): array {
		$property = (string)$request->mapping->identifier;
		$found    = $this->objects->searchObjects(
			query: [
				'@self'   => ['register' => (int)$request->register->getId(), 'schema' => (int)$request->schema->getId()],
				$property => $data[$property],
				'_limit'  => 2,
			]
		);
		if (is_array($found) === false) {
			return [];
		}

		return array_values(array_filter(array_map(self::uuidOf(...), $found), static fn (?string $uuid): bool => $uuid !== null));
	}//end existing()

	/**
	 * The uuid of one search hit, entity or serialised, or null when it carries none.
	 *
	 * @param mixed $object The hit.
	 *
	 * @return string|null The uuid.
	 */
	private static function uuidOf(mixed $object): ?string {
		if ($object instanceof ObjectEntity) {
			return (string)$object->getUuid();
		}

		if (is_array($object) === true && isset($object['@self']['id']) === true) {
			return (string)$object['@self']['id'];
		}

		return null;
	}//end uuidOf()
}//end class
