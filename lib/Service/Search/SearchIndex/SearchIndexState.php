<?php

/**
 * SearchIndexState: whether the unified search index is on, and which tables it covers.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Search\SearchIndex
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link https://OpenRegister.app
 * @spec openspec/specs/unified-search-provider/spec.md#requirement-unified-search-must-ask-a-per-object-index-which-schemas-can-hold-a-hit-when-it-is-enabled
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Search\SearchIndex;

use OCP\IAppConfig;

/**
 * The flag, the per-table sync times, the covered schemas and the sync cursor, in app config.
 *
 * The flag is off by default: `occ config:app:set openregister search_index_enabled --value=true`.
 * A schema counts as covered only once every object table of it has been synced in full;
 * unified search keeps searching an uncovered schema the old way.
 *
 * @spec openspec/specs/unified-search-provider/spec.md#requirement-unified-search-must-ask-a-per-object-index-which-schemas-can-hold-a-hit-when-it-is-enabled
 */
class SearchIndexState {

	/**
	 * The app id.
	 *
	 * @var string
	 */
	private const APP = 'openregister';

	/**
	 * The flag.
	 *
	 * @var string
	 */
	public const KEY_ENABLED = 'search_index_enabled';

	/**
	 * Per table (`<register>_<schema>`), the unix time its last full sync started.
	 *
	 * @var string
	 */
	public const KEY_SYNCED = 'search_index_synced';

	/**
	 * The schema ids whose every object table is synced.
	 *
	 * @var string
	 */
	public const KEY_COVERED = 'search_index_covered';

	/**
	 * The schema ids holding an object whose text was cut; the index never narrows them away.
	 *
	 * @var string
	 */
	public const KEY_CUT = 'search_index_cut';

	/**
	 * The table sync in progress: table, last object id, start time.
	 *
	 * @var string
	 */
	public const KEY_CURSOR = 'search_index_cursor';

	/**
	 * The keys stored lazy: Nextcloud loads them only when they are read, not with every request.
	 *
	 * @var list<string>
	 */
	private const LAZY_KEYS = [self::KEY_SYNCED, self::KEY_CURSOR];

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig The app config.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * Whether an administrator switched the index on.
	 *
	 * @return bool
	 */
	public function enabled(): bool {
		return in_array(strtolower(trim($this->appConfig->getValueString(self::APP, self::KEY_ENABLED, 'false'))), ['1', 'true', 'yes', 'on'], true);
	}//end enabled()

	/**
	 * The schema ids the index covers in full.
	 *
	 * @return array<int, int>
	 */
	public function coveredSchemas(): array {
		return array_values(array_map('intval', $this->json(key: self::KEY_COVERED, lazy: false)));
	}//end coveredSchemas()

	/**
	 * Record the schemas covered in full.
	 *
	 * @param array<int, int> $schemaIds The schema ids.
	 *
	 * @return void
	 */
	public function setCoveredSchemas(array $schemaIds): void {
		$this->setJson(key: self::KEY_COVERED, value: array_values(array_unique(array_map('intval', $schemaIds))));
	}//end setCoveredSchemas()

	/**
	 * The schema ids holding an object whose indexed text was cut.
	 *
	 * @return array<int, int>
	 */
	public function cutSchemas(): array {
		return array_values(array_map('intval', $this->json(key: self::KEY_CUT, lazy: false)));
	}//end cutSchemas()

	/**
	 * Record that a schema holds an object whose indexed text was cut.
	 *
	 * @param int $schemaId The schema id.
	 *
	 * @return void
	 */
	public function markCut(int $schemaId): void {
		$cut = $this->cutSchemas();
		if (in_array($schemaId, $cut, true) === true) {
			return;
		}

		$cut[] = $schemaId;
		$this->setJson(key: self::KEY_CUT, value: $cut);
	}//end markCut()

	/**
	 * When each table's last full sync started, by `<register>_<schema>`.
	 *
	 * @return array<string, int>
	 */
	public function syncedTables(): array {
		return array_map('intval', $this->json(key: self::KEY_SYNCED, lazy: true));
	}//end syncedTables()

	/**
	 * Record the sync times of the tables.
	 *
	 * @param array<string, int> $synced The sync start time per table key.
	 *
	 * @return void
	 */
	public function setSyncedTables(array $synced): void {
		$this->setJson(key: self::KEY_SYNCED, value: $synced);
	}//end setSyncedTables()

	/**
	 * The table sync in progress, or null.
	 *
	 * @return array{table: string, lastId: int, startedAt: int}|null
	 */
	public function cursor(): ?array {
		$cursor = $this->json(key: self::KEY_CURSOR, lazy: true);
		if (isset($cursor['table'], $cursor['lastId'], $cursor['startedAt']) === false) {
			return null;
		}

		return ['table' => (string) $cursor['table'], 'lastId' => (int) $cursor['lastId'], 'startedAt' => (int) $cursor['startedAt']];
	}//end cursor()

	/**
	 * Record or clear the table sync in progress.
	 *
	 * @param array{table: string, lastId: int, startedAt: int}|null $cursor The cursor; null clears it.
	 *
	 * @return void
	 */
	public function setCursor(?array $cursor): void {
		$this->setJson(key: self::KEY_CURSOR, value: ($cursor ?? []));
	}//end setCursor()

	/**
	 * Read a JSON value.
	 *
	 * @param string $key  The key.
	 * @param bool   $lazy Whether the key is stored lazy (read only when asked).
	 *
	 * @return array<array-key, mixed> The value; empty when missing or unreadable.
	 */
	private function json(string $key, bool $lazy): array {
		$decoded = json_decode($this->appConfig->getValueString(self::APP, $key, '[]', lazy: $lazy), true);

		if (is_array($decoded) === false) {
			return [];
		}

		return $decoded;
	}//end json()

	/**
	 * Write a JSON value.
	 *
	 * A key in LAZY_KEYS is stored lazy, every other one eagerly.
	 *
	 * @param string                  $key   The key.
	 * @param array<array-key, mixed> $value The value.
	 *
	 * @return void
	 */
	private function setJson(string $key, array $value): void {
		$lazy = in_array($key, self::LAZY_KEYS, true);
		$this->appConfig->setValueString(self::APP, $key, (string) json_encode($value), lazy: $lazy);
	}//end setJson()
}//end class
