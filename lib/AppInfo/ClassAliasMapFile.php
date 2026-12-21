<?php

/**
 * OpenRegister Class Alias Map File
 *
 * Reads a class alias map file: the JSON source and its compiled PHP copy.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category AppInfo
 * @package  OCA\OpenRegister\AppInfo
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\AppInfo;

use UnexpectedValueException;

/**
 * One class alias map file, read for ClassAliasMap.
 *
 * @spec exclude Reads the class alias map for the autoloader plumbing; no behaviour of its own.
 */
final class ClassAliasMapFile {

	/**
	 * Constructor.
	 *
	 * @param string $path The JSON map file.
	 *
	 * @spec exclude Reads the class alias map for the autoloader plumbing; no behaviour of its own.
	 */
	public function __construct(
		private readonly string $path,
	) {
	}//end __construct()

	/**
	 * The entries of the JSON file, with their flags defaulted. A missing file is an empty map.
	 *
	 * @return array<string, array{class: string, eager: bool, service: bool}>
	 *
	 * @throws UnexpectedValueException When the file is not a valid map.
	 *
	 * @spec exclude Reads the class alias map for the autoloader plumbing; no behaviour of its own.
	 */
	public function entries(): array {
		if (is_file($this->path) === false) {
			return [];
		}

		$entries = [];
		foreach ($this->readAliases() as $old => $entry) {
			$entries[(string) $old] = $this->entryFrom(old: (string) $old, entry: $entry);
		}

		return $entries;
	}//end entries()

	/**
	 * The entries of the compiled map, when it was generated from this JSON file (same size).
	 *
	 * A JSON file edited after the last generation nearly always changes size; the map is then read from the
	 * JSON, and tests/Unit/Architecture/ClassAliasStubTest fails until the generator runs again.
	 *
	 * @param string $compiledPath The generated PHP file.
	 *
	 * @return array<string, array{class: string, eager: bool, service: bool}>|null Null when absent or stale.
	 *
	 * @spec exclude Reads the class alias map for the autoloader plumbing; no behaviour of its own.
	 */
	public function compiledEntries(string $compiledPath): ?array {
		if (is_file($compiledPath) === false) {
			return null;
		}

		$compiled = include $compiledPath;
		if (is_array($compiled) === false || is_array($compiled['entries'] ?? null) === false
			|| is_file($this->path) === false || ($compiled['jsonSize'] ?? null) !== filesize($this->path)
		) {
			return null;
		}

		return $compiled['entries'];
	}//end compiledEntries()

	/**
	 * The `aliases` object of a map file.
	 *
	 * @return array<array-key, mixed>
	 *
	 * @throws UnexpectedValueException When the file has no aliases object.
	 */
	private function readAliases(): array {
		$data = json_decode((string) file_get_contents($this->path), true);
		if (is_array($data) === false || is_array($data['aliases'] ?? null) === false) {
			throw new UnexpectedValueException('The class alias map has no "aliases" object: '.$this->path);
		}

		return $data['aliases'];
	}//end readAliases()

	/**
	 * One entry of a map file, with its flags defaulted: lazy, and a container alias.
	 *
	 * @param string $old   The old name.
	 * @param mixed  $entry The entry as read from the file.
	 *
	 * @return array{class: string, eager: bool, service: bool}
	 *
	 * @throws UnexpectedValueException When the entry names no class.
	 */
	private function entryFrom(string $old, mixed $entry): array {
		if (is_array($entry) === false || is_string($entry['class'] ?? null) === false) {
			throw new UnexpectedValueException('The class alias map entry for '.$old.' names no class.');
		}

		return [
			'class'   => $entry['class'],
			'eager'   => ($entry['eager'] ?? false) === true,
			'service' => ($entry['service'] ?? true) === true,
		];
	}//end entryFrom()
}//end class
