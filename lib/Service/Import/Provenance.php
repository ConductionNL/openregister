<?php

/**
 * The foreign identity of an integriq MigrationRecord (#4167).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-a-migration-record-is-matched-on-its-provenance
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

/**
 * A migration record's provenance: who it came from and its key there.
 *
 * Read from integriq's `MigrationRecord` shape (`kind`, `data`, `provenance`
 * `{provider, sourceIdentifier, readAt}`, `match` `{matchable}`). The source
 * reader carries it on the row under {@see self::ROW_KEY}; the preview strips it
 * before the row is mapped, matches on it under the reserved match key
 * {@see self::MATCH_KEY}, and the commit writes it to the provenance ledger.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-a-migration-record-is-matched-on-its-provenance
 */
final class Provenance {

	/**
	 * The row key the source reader puts a record's provenance under.
	 *
	 * @var string
	 */
	public const ROW_KEY = '@provenance';

	/**
	 * The reserved match key: match each record on its provenance.
	 *
	 * @var string
	 */
	public const MATCH_KEY = '@provenance';

	/**
	 * Constructor.
	 *
	 * @param string $provider         The system the record came from, such as `redmine`.
	 * @param string $sourceIdentifier The record's key in that system.
	 * @param bool   $matchable        False for a kind without a stable key: create, never match.
	 */
	public function __construct(
		public readonly string $provider,
		public readonly string $sourceIdentifier,
		public readonly bool $matchable,
	) {
	}//end __construct()

	/**
	 * Whether a decoded JSON entry is a MigrationRecord.
	 *
	 * @param array<mixed> $entry The entry.
	 *
	 * @return bool True when it carries a data object and a usable provenance.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-a-migration-record-is-matched-on-its-provenance
	 */
	public static function isRecord(array $entry): bool {
		return is_array($entry['data'] ?? null) === true
			&& is_array($entry['provenance'] ?? null) === true
			&& self::fromArray(value: $entry['provenance'] + ['matchable' => ($entry['match']['matchable'] ?? true)]) !== null;
	}//end isRecord()

	/**
	 * The row data of a MigrationRecord: its data, with its provenance under {@see self::ROW_KEY}.
	 *
	 * @param array<mixed> $entry A MigrationRecord ({@see self::isRecord()}).
	 *
	 * @return array<string, mixed> The row data.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-a-migration-record-is-matched-on-its-provenance
	 */
	public static function rowData(array $entry): array {
		$data = $entry['data'];
		$data[self::ROW_KEY] = [
			'provider' => (string)$entry['provenance']['provider'],
			'sourceIdentifier' => (string)$entry['provenance']['sourceIdentifier'],
			'matchable' => (($entry['match']['matchable'] ?? true) !== false),
		];

		return $data;
	}//end rowData()

	/**
	 * Split row data into the data the schema sees and the provenance it carried.
	 *
	 * @param array<string, mixed> $data The row data.
	 *
	 * @return array{0: array<string, mixed>, 1: Provenance|null} The data without the provenance, and the provenance.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-a-migration-record-is-matched-on-its-provenance
	 */
	public static function split(array $data): array {
		$provenance = null;
		if (is_array($data[self::ROW_KEY] ?? null) === true) {
			$provenance = self::fromArray(value: $data[self::ROW_KEY]);
		}

		unset($data[self::ROW_KEY]);

		return [$data, $provenance];
	}//end split()

	/**
	 * Read a provenance block; null when the provider or the identifier is missing.
	 *
	 * @param array<mixed> $value The block.
	 *
	 * @return Provenance|null The provenance.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-a-migration-record-is-matched-on-its-provenance
	 */
	public static function fromArray(array $value): ?Provenance {
		$value     += ['provider' => null, 'sourceIdentifier' => null, 'matchable' => true];
		$provider   = self::boundedText(value: $value['provider'], max: 64);
		$identifier = self::boundedText(value: $value['sourceIdentifier'], max: 255);
		if ($provider === null || $identifier === null) {
			return null;
		}

		return new Provenance(provider: $provider, sourceIdentifier: $identifier, matchable: ($value['matchable'] !== false));
	}//end fromArray()

	/**
	 * A scalar as trimmed text of at least one and at most $max characters, or null.
	 *
	 * @param mixed $value The stored value.
	 * @param int   $max   The longest text allowed.
	 *
	 * @return string|null The text, or null when it is not a scalar, empty or too long.
	 */
	private static function boundedText(mixed $value, int $max): ?string {
		if (is_scalar($value) === false) {
			return null;
		}

		$text = trim((string)$value);
		if ($text === '' || strlen($text) > $max) {
			return null;
		}

		return $text;
	}//end boundedText()
}//end class
