<?php

/**
 * ClassAliasMapFile: reads the class alias map from its JSON file or its compiled copy.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category AppInfo
 * @package  OCA\OpenRegister\AppInfo
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\AppInfo;

use UnexpectedValueException;

/**
 * Reads the entries of a class alias map: from the compiled PHP copy while it is current,
 * otherwise from the JSON file, with each entry's flags defaulted (lazy, and a container alias).
 *
 * {@see ClassAliasMap} applies the entries; this class only reads them.
 */
final class ClassAliasMapFile {

	/**
	 * The entries of the compiled map, when it was generated from this JSON file (same size).
	 *
	 * A JSON file edited after the last generation nearly always changes size; the map is then read from the
	 * JSON, and tests/Unit/Architecture/ClassAliasStubTest fails until the generator runs again.
	 *
	 * @param string $jsonPath     The JSON file.
	 * @param string $compiledPath The generated PHP file.
	 *
	 * @return array<string, array{class: string, eager: bool, service: bool}>|null Null when absent or stale.
	 */
	public function compiledEntries(string $jsonPath, string $compiledPath): array|null {
		if (is_file($compiledPath) === false) {
			return null;
		}

		$compiled = include $compiledPath;
		if ($this->isCurrentCompilation(compiled: $compiled, jsonPath: $jsonPath) === false) {
			return null;
		}

		return $compiled['entries'];
	}//end compiledEntries()

	/**
	 * Whether a compiled map holds entries and was built from the JSON map as it is now (same size).
	 *
	 * @param mixed  $compiled What the compiled file returned.
	 * @param string $jsonPath The JSON map it was compiled from.
	 *
	 * @return bool True when the compiled entries may be used.
	 */
	private function isCurrentCompilation(mixed $compiled, string $jsonPath): bool {
		return is_array($compiled) === true && is_array($compiled['entries'] ?? null) === true
			&& is_file($jsonPath) === true && ($compiled['jsonSize'] ?? null) === filesize($jsonPath);
	}//end isCurrentCompilation()

	/**
	 * The entries of a JSON map file, with their flags defaulted. A missing file has none; a malformed one throws.
	 *
	 * @param string $path The JSON file.
	 *
	 * @return array<string, array{class: string, eager: bool, service: bool}>
	 *
	 * @throws UnexpectedValueException When the file is not a valid map.
	 */
	public function jsonEntries(string $path): array {
		if (is_file($path) === false) {
			return [];
		}

		$entries = [];
		foreach ($this->readAliases(path: $path) as $old => $entry) {
			$entries[(string) $old] = $this->entryFrom(old: (string) $old, entry: $entry);
		}

		return $entries;
	}//end jsonEntries()

	/**
	 * The `aliases` object of a map file.
	 *
	 * @param string $path The JSON file.
	 *
	 * @return array<array-key, mixed>
	 *
	 * @throws UnexpectedValueException When the file has no aliases object.
	 */
	private function readAliases(string $path): array {
		$data = json_decode((string) file_get_contents($path), true);
		if (is_array($data) === false || is_array($data['aliases'] ?? null) === false) {
			throw new UnexpectedValueException('The class alias map has no "aliases" object: '.$path);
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
