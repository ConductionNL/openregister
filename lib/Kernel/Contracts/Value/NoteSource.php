<?php

/**
 * OpenRegister NoteSource.
 *
 * Where a copied note came from: the source system, its id there, a link, the source's version
 * and free metadata such as the original author.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Kernel\Contracts\Value
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Value;

/**
 * The source link of a note copied from another system.
 *
 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
 */
final class NoteSource {

	/**
	 * The text fields of a link, in the order they are stored.
	 *
	 * @var array<int, string>
	 */
	public const FIELDS = ['system', 'externalId', 'url', 'version'];

	/**
	 * Constructor.
	 *
	 * @param array<string, string> $fields   The non-empty text fields, keyed by FIELDS.
	 * @param array<string, mixed>  $metadata Free metadata, e.g. `originalAuthor`.
	 */
	private function __construct(
		private readonly array $fields,
		private readonly array $metadata,
	) {
	}//end __construct()

	/**
	 * A link from loose values; null when it names neither a system nor an id.
	 *
	 * @param array<string, mixed> $raw `system`, `externalId`, `url`, `version` and `metadata`.
	 *
	 * @return self|null The link, or null for none.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
	 */
	public static function fromArray(array $raw): ?self {
		$fields = [];
		foreach (self::FIELDS as $key) {
			$fields[$key] = self::textOf(value: ($raw[$key] ?? null));
		}

		$fields = array_filter($fields, static fn (string $value): bool => $value !== '');
		if (isset($fields['system']) === false && isset($fields['externalId']) === false) {
			return null;
		}

		return new self(fields: $fields, metadata: self::metadataOf(raw: $raw));
	}//end fromArray()

	/**
	 * A loose value as trimmed text; empty for a non-scalar.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string The text.
	 */
	private static function textOf(mixed $value): string {
		if (is_scalar($value) === false) {
			return '';
		}

		return trim((string) $value);
	}//end textOf()

	/**
	 * The free metadata of loose values; empty when it is no map.
	 *
	 * @param array<string, mixed> $raw The loose values.
	 *
	 * @return array<string, mixed> The metadata.
	 */
	private static function metadataOf(array $raw): array {
		if (is_array($raw['metadata'] ?? null) === false) {
			return [];
		}

		return $raw['metadata'];
	}//end metadataOf()

	/**
	 * The source's own version or last-modified time, or null when the link carries none.
	 *
	 * @return string|null The version.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-sync-applies-the-newest-source-version-and-records-a-conflict-req-syn-010
	 */
	public function version(): ?string {
		return $this->fields['version'] ?? null;
	}//end version()

	/**
	 * The id in the source system, or null when the link names only the system.
	 *
	 * @return string|null The source id.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
	 */
	public function externalId(): ?string {
		return $this->fields['externalId'] ?? null;
	}//end externalId()

	/**
	 * The link as stored in a note's metadata.
	 *
	 * @return array<string, mixed> The non-empty fields, plus `metadata` when there is any.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
	 */
	public function toArray(): array {
		if ($this->metadata === []) {
			return $this->fields;
		}

		return $this->fields + ['metadata' => $this->metadata];
	}//end toArray()
}//end class
