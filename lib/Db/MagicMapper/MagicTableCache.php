<?php

/**
 * MagicTableCache: the per-process memo of which magic tables exist.
 *
 * @category Handler
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

/**
 * Three per-process memos keyed by 'registerId_schemaId': when the table was
 * last seen to exist, its table name, and whether its columns were verified.
 *
 * The memos are static on purpose: every MagicMapper and MagicTableHandler in
 * one PHP process shares them, so a table checked once is not queried again.
 * Callers reach them through an instance (`new MagicTableCache()`), which holds
 * no state of its own.
 */
final class MagicTableCache {

	/**
	 * When each table was last seen to exist (key => timestamp).
	 *
	 * @var array<string, int>
	 */
	private static array $existsAt = [];

	/**
	 * The table name of each register+schema pair (key => table name).
	 *
	 * @var array<string, string>
	 */
	private static array $tableNames = [];

	/**
	 * The tables whose columns were verified in this process (key => true).
	 *
	 * @var array<string, bool>
	 */
	private static array $columnsVerified = [];

	/**
	 * When the table was last seen to exist.
	 *
	 * @param string $key Cache key.
	 *
	 * @return int|null The timestamp, or null when not cached.
	 */
	public function existsAt(string $key): ?int {
		return self::$existsAt[$key] ?? null;
	}//end existsAt()

	/**
	 * Whether the table was seen to exist less than $timeout seconds ago.
	 *
	 * An expired answer is forgotten, so the next caller checks the database.
	 *
	 * @param string $key     Cache key.
	 * @param int    $timeout How long an answer is trusted, in seconds.
	 *
	 * @return bool True for a fresh answer.
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md
	 */
	public function existsWithin(string $key, int $timeout): bool {
		$cachedTime = $this->existsAt(key: $key);
		if ($cachedTime === null) {
			return false;
		}

		if ((time() - $cachedTime) < $timeout) {
			return true;
		}

		$this->forgetExists(key: $key);
		return false;
	}//end existsWithin()

	/**
	 * Remember that the table exists.
	 *
	 * @param string $key   Cache key.
	 * @param int    $value Timestamp.
	 *
	 * @return void
	 */
	public function markExists(string $key, int $value): void {
		self::$existsAt[$key] = $value;
	}//end markExists()

	/**
	 * Forget that the table exists.
	 *
	 * @param string $key Cache key.
	 *
	 * @return void
	 */
	public function forgetExists(string $key): void {
		unset(self::$existsAt[$key]);
	}//end forgetExists()

	/**
	 * Remember the table name of a register+schema pair.
	 *
	 * @param string $key   Cache key.
	 * @param string $value Table name.
	 *
	 * @return void
	 */
	public function rememberTableName(string $key, string $value): void {
		self::$tableNames[$key] = $value;
	}//end rememberTableName()

	/**
	 * The cache key of a table known to exist, by its table name.
	 *
	 * @param string $tableName Table name.
	 *
	 * @return string|null The key, or null when no existing table has that name.
	 */
	public function existingKeyOf(string $tableName): ?string {
		foreach (array_keys(self::$existsAt) as $key) {
			if ((self::$tableNames[$key] ?? null) === $tableName) {
				return (string) $key;
			}
		}

		return null;
	}//end existingKeyOf()

	/**
	 * Mark the table's columns as verified for this process.
	 *
	 * @param string $key Cache key.
	 *
	 * @return void
	 */
	public function markColumnsVerified(string $key): void {
		self::$columnsVerified[$key] = true;
	}//end markColumnsVerified()

	/**
	 * Whether the table's columns were verified in this process.
	 *
	 * @param string $key Cache key.
	 *
	 * @return bool True when verified.
	 */
	public function columnsVerified(string $key): bool {
		return isset(self::$columnsVerified[$key]);
	}//end columnsVerified()

	/**
	 * Forget everything about one table.
	 *
	 * @param string $key Cache key.
	 *
	 * @return void
	 */
	public function forget(string $key): void {
		unset(self::$existsAt[$key], self::$tableNames[$key], self::$columnsVerified[$key]);
	}//end forget()

	/**
	 * Forget every table.
	 *
	 * @return void
	 */
	public function clear(): void {
		self::$existsAt        = [];
		self::$tableNames      = [];
		self::$columnsVerified = [];
	}//end clear()
}//end class
