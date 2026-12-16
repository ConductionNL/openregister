<?php

/**
 * ExportProfileWriter — one profile, one field order, one value mode, stated.
 *
 * A file that mixes raw codes and rendered labels is a file somebody has to
 * guess about, and a file whose column order follows whichever screen was open
 * last is one a receiving system cannot read by position. The profile settles
 * both, once, and the file says which answer it got (design D-4).
 *
 * WHERE THE MODE IS WRITTEN. A JSON export carries it in the envelope beside
 * the rows. A CSV has nowhere to put it, so the writer puts it on a first line
 * beginning with `#`, ahead of the header row. That line is part of the
 * contract, not decoration: a consumer skips it the way it skips any comment
 * line, and it is the only thing standing between a receiving system and
 * inferring the mode from the data. The same values go out as response headers
 * for callers who would rather not parse anything.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\Export
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Export;

use DateTimeImmutable;
use OCA\OpenRegister\Db\ExportProfile;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Formats\UuidFormat;
use OCA\OpenRegister\Kernel\Contracts\ObjectNameCacheInterface;
use Throwable;

/**
 * Projects objects onto a profile's field set and writes them out.
 *
 * What a single cell SAYS is {@see ExportValueRenderer}'s job, not this one's.
 * The two were one class until the split: deciding the column order and
 * deciding how a code list value reads are different questions, and only the
 * second one differs between the two value modes.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Export
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
class ExportProfileWriter implements ExportProfileWriterInterface {
	/**
	 * Wire the name resolver and the value renderer.
	 *
	 * @param ObjectNameCacheInterface        $cacheHandler Uuid to name resolution for rendered relations.
	 * @param ExportValueRenderer $renderer     What a single cell says, in the profile's mode.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectNameCacheInterface $cacheHandler,
		private readonly ExportValueRenderer $renderer,
	) {
	}//end __construct()

	/**
	 * Write the objects the profile declares, in the order it declares them.
	 *
	 * @param ProfileProjection $projection The profile and the schema, when it resolves, for enum labels and relation hints.
	 * @param ObjectEntity[]    $objects    The objects to write.
	 *
	 * @return array{bytes: string, rowCount: int, metadata: array<string, mixed>} The file and what it is.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function write(ProfileProjection $projection, array $objects): array {
		return $this->writeProjection(run: new ProjectionRun(profile: $projection->profile, schema: $projection->schema), objects: $objects);
	}//end write()

	/**
	 * Write one projection as the file its profile asks for.
	 *
	 * @param ProjectionRun  $run     The profile, its schema and its field set.
	 * @param ObjectEntity[] $objects The objects to write.
	 *
	 * @return array{bytes: string, rowCount: int, metadata: array<string, mixed>} The file and what it is.
	 */
	private function writeProjection(ProjectionRun $run, array $objects): array {
		$rows = $this->rows(run: $run, objects: $objects);
		$metadata = $this->metadataFor(run: $run, rowCount: count($rows));

		return [
			'bytes' => $this->encoded(metadata: $metadata, rows: $rows),
			'rowCount' => count($rows),
			'metadata' => $metadata,
		];
	}//end writeProjection()

	/**
	 * What the file says about itself: the profile, its value mode and format, the fields and the row count.
	 *
	 * @param ProjectionRun $run      The profile and its fields.
	 * @param int           $rowCount The rows written.
	 *
	 * @return array<string, mixed> The metadata.
	 */
	private function metadataFor(ProjectionRun $run, int $rowCount): array {
		$profile = $run->profile;

		return [
			'profile' => ($profile->getName() ?? ''),
			'profileUuid' => ($profile->getUuid() ?? ''),
			'valueMode' => ($profile->getValueMode() ?? ExportProfile::MODE_STORED),
			'format' => ($profile->getFormat() ?? 'csv'),
			'fields' => $run->fields,
			'rowCount' => $rowCount,
			'generatedAt' => (new DateTimeImmutable())->format(DATE_ATOM),
		];
	}//end metadataFor()

	/**
	 * The file's bytes in the profile's format: a JSON envelope, or else CSV.
	 *
	 * @param array<string, mixed>           $metadata The metadata, carrying the format.
	 * @param array<int, array<string, mixed>> $rows     The projected rows.
	 *
	 * @return string The bytes.
	 */
	private function encoded(array $metadata, array $rows): string {
		if ($metadata['format'] === 'json') {
			return $this->toJson(metadata: $metadata, rows: $rows);
		}

		return $this->toCsv(metadata: $metadata, rows: $rows);
	}//end encoded()

	/**
	 * One CSV data line for a single object, with no header and no metadata.
	 *
	 * The whole-set extract writes one object at a time into a file that is
	 * already open, so it needs the row without the envelope the request path
	 * builds around it.
	 *
	 * @param ProfileProjection $projection The profile and the schema, when it resolves.
	 * @param ObjectEntity      $object     The object.
	 *
	 * @return string The CSV line, newline terminated.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	#[\Override]
	public function csvLineFor(ProfileProjection $projection, ObjectEntity $object): string {
		$run = new ProjectionRun(profile: $projection->profile, schema: $projection->schema);
		$rows = $this->rows(run: $run, objects: [$object]);
		if ($rows === []) {
			return '';
		}

		return $this->csvRow(row: $rows[0], fields: $run->fields) . "\n";
	}//end csvLineFor()

	/**
	 * The CSV header line for a profile, with its metadata line above it.
	 *
	 * @param ExportProfile $profile The profile.
	 *
	 * @return string The two opening lines of a whole-set file.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	#[\Override]
	public function csvOpeningFor(ExportProfile $profile): string {
		$fields = $profile->getFieldsArray();
		$metadata = [
			'profile' => ($profile->getName() ?? ''),
			'profileUuid' => ($profile->getUuid() ?? ''),
			'valueMode' => ($profile->getValueMode() ?? ExportProfile::MODE_STORED),
			'format' => 'csv',
			'generatedAt' => (new DateTimeImmutable())->format(DATE_ATOM),
		];

		return $this->metadataLine(metadata: $metadata) . "\n"
			. implode(',', array_map([$this, 'csvCell'], $fields)) . "\n";
	}//end csvOpeningFor()

	/**
	 * Project every object onto the field set.
	 *
	 * @param ProjectionRun  $run     The profile, its schema and its field set.
	 * @param ObjectEntity[] $objects The objects.
	 *
	 * @return array<int, array<string, mixed>> One map per object, keyed by field.
	 */
	private function rows(ProjectionRun $run, array $objects): array {
		$columns = $this->columnsFor(run: $run, objects: $objects);

		$rows = [];
		foreach ($objects as $object) {
			if ($object instanceof ObjectEntity === false) {
				continue;
			}

			$rows[] = $this->rowFor(object: $object, columns: $columns);
		}

		return $rows;
	}//end rows()

	/**
	 * How each field renders: null for every field in the stored mode.
	 *
	 * @param ProjectionRun  $run     The profile, its schema and its field set.
	 * @param ObjectEntity[] $objects The objects, whose relations are named in the rendered mode.
	 *
	 * @return array<string, ColumnRendering|null> Per field, in the profile's order.
	 */
	private function columnsFor(ProjectionRun $run, array $objects): array {
		if ($run->rendered() === false) {
			return array_fill_keys($run->fields, null);
		}

		$names = $this->nameMap(objects: $objects, fields: $run->fields);
		$properties = ($run->schema?->getProperties() ?? []);

		$columns = [];
		foreach ($run->fields as $field) {
			$columns[$field] = new ColumnRendering(property: ($properties[$field] ?? []), names: $names);
		}

		return $columns;
	}//end columnsFor()

	/**
	 * One object projected onto the columns.
	 *
	 * @param ObjectEntity                        $object  The object.
	 * @param array<string, ColumnRendering|null> $columns How each field renders; null writes it stored.
	 *
	 * @return array<string, mixed> The row, keyed by field.
	 */
	private function rowFor(ObjectEntity $object, array $columns): array {
		$row = [];
		foreach ($columns as $field => $column) {
			$raw = $this->rawValue(object: $object, field: (string)$field);
			if ($column === null) {
				$row[$field] = $this->renderer->stored(value: $raw);
				continue;
			}

			$row[$field] = $this->renderer->rendered(value: $raw, column: $column);
		}

		return $row;
	}//end rowFor()

	/**
	 * The value the object holds for one declared field.
	 *
	 * `@self.` addresses the metadata the object carries beside its data, the
	 * same prefix the list and the spreadsheet export already use, so a profile
	 * is written in the vocabulary an administrator already has.
	 *
	 * @param ObjectEntity $object The object.
	 * @param string       $field  The declared field.
	 *
	 * @return mixed The raw value, or null when the object does not carry it.
	 */
	private function rawValue(ObjectEntity $object, string $field) {
		if (str_starts_with(haystack: $field, needle: '@self.') === true) {
			$meta = substr(string: $field, offset: 6);

			return ($object->getObjectArray()[$meta] ?? null);
		}

		return ($object->getObject()[$field] ?? null);
	}//end rawValue()





	/**
	 * Resolve every uuid the declared fields carry to an object name.
	 *
	 * @param ObjectEntity[] $objects The objects.
	 * @param array<int, string> $fields The ordered field set.
	 *
	 * @return array<string, string> Uuid to name.
	 */
	private function nameMap(array $objects, array $fields): array {
		$map = $this->namesOf(objects: $objects);

		$missing = array_values(array_diff(array_unique($this->referencedUuids(objects: $objects, fields: $fields)), array_keys($map)));
		if ($missing === []) {
			return $map;
		}

		try {
			return array_merge($map, $this->cacheHandler->getMultipleObjectNames($missing));
		} catch (Throwable $e) {
			// A name that cannot be resolved renders as the uuid it already was.
			// Failing the whole export over one unresolvable relation would turn
			// a cosmetic gap into a missed aanlevering.
			return $map;
		}
	}//end nameMap()

	/**
	 * The names the exported objects carry themselves, by uuid.
	 *
	 * @param array<int, mixed> $objects The objects being exported.
	 *
	 * @return array<string, string> Uuid to name.
	 */
	private function namesOf(array $objects): array {
		$map = [];
		foreach ($objects as $object) {
			if ($object instanceof ObjectEntity === false) {
				continue;
			}

			$uuid = $object->getUuid();
			$name = $object->getName();
			if ($uuid !== null && $name !== null) {
				$map[$uuid] = $name;
			}
		}

		return $map;
	}//end namesOf()

	/**
	 * The uuids the exported fields refer to, in the order they are met.
	 *
	 * @param array<int, mixed>  $objects The objects being exported.
	 * @param array<int, string> $fields  The exported fields.
	 *
	 * @return array<int, string> The referenced uuids, possibly repeated.
	 */
	private function referencedUuids(array $objects, array $fields): array {
		$uuids = [];
		foreach ($objects as $object) {
			if ($object instanceof ObjectEntity === false) {
				continue;
			}

			$data = $object->getObject();
			foreach ($fields as $field) {
				$this->collectUuids(value: ($data[$field] ?? null), uuids: $uuids);
			}
		}

		return $uuids;
	}//end referencedUuids()

	/**
	 * Collect the uuid-shaped strings out of a value.
	 *
	 * @param mixed $value The value.
	 * @param array<int, string> $uuids The collected uuids, by reference.
	 *
	 * @return void
	 */
	private function collectUuids($value, array &$uuids): void {
		if (is_array($value) === true) {
			foreach ($value as $item) {
				$this->collectUuids(value: $item, uuids: $uuids);
			}

			return;
		}

		if (is_string($value) === false) {
			return;
		}

		if (UuidFormat::isCanonical(value: $value) === true) {
			$uuids[] = $value;
		}
	}//end collectUuids()

	/**
	 * The file as JSON, with the metadata in the envelope.
	 *
	 * @param array<string, mixed>             $metadata The metadata, whose `fields` is the ordered field set.
	 * @param array<int, array<string, mixed>> $rows     The projected rows.
	 *
	 * @return string The bytes.
	 */
	private function toJson(array $metadata, array $rows): string {
		$ordered = [];
		foreach ($rows as $row) {
			$entry = [];
			foreach ($metadata['fields'] as $field) {
				$entry[$field] = ($row[$field] ?? '');
			}

			$ordered[] = $entry;
		}

		return (string)json_encode(
			['export' => $metadata, 'results' => $ordered],
			(JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
		);
	}//end toJson()

	/**
	 * The file as CSV, with the metadata on its first line.
	 *
	 * @param array<string, mixed>             $metadata The metadata, whose `fields` is the ordered field set.
	 * @param array<int, array<string, mixed>> $rows     The projected rows.
	 *
	 * @return string The bytes.
	 */
	private function toCsv(array $metadata, array $rows): string {
		$lines = [
			$this->metadataLine(metadata: $metadata),
			implode(',', array_map([$this, 'csvCell'], $metadata['fields'])),
		];

		foreach ($rows as $row) {
			$lines[] = $this->csvRow(row: $row, fields: $metadata['fields']);
		}

		return implode("\n", $lines) . "\n";
	}//end toCsv()

	/**
	 * The metadata line that opens a CSV export.
	 *
	 * @param array<string, mixed> $metadata The metadata.
	 *
	 * @return string The line, without its newline.
	 */
	private function metadataLine(array $metadata): string {
		$parts = [];
		foreach (['profile', 'profileUuid', 'valueMode', 'generatedAt'] as $key) {
			$parts[] = $key . '=' . (string)($metadata[$key] ?? '');
		}

		return self::CSV_METADATA_PREFIX . implode(' ', $parts);
	}//end metadataLine()

	/**
	 * One CSV row, in the profile's field order.
	 *
	 * @param array<string, mixed> $row The projected row.
	 * @param array<int, string> $fields The ordered field set.
	 *
	 * @return string The line, without its newline.
	 */
	private function csvRow(array $row, array $fields): string {
		$cells = [];
		foreach ($fields as $field) {
			$cells[] = $this->csvCell(value: (string)($row[$field] ?? ''));
		}

		return implode(',', $cells);
	}//end csvRow()

	/**
	 * Quote one CSV cell.
	 *
	 * @param string $value The cell value.
	 *
	 * @return string The quoted cell.
	 */
	private function csvCell(string $value): string {
		return '"' . str_replace('"', '""', (string)SpreadsheetCell::csvValue(value: $value)) . '"';
	}//end csvCell()
}//end class
