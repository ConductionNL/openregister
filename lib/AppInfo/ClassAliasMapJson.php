<?php

/**
 * ClassAliasMapJson: the entries of a class alias map file.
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
 * Reads the `aliases` object of a JSON map file into {@see ClassAliasMap} entries,
 * with each entry's flags defaulted: lazy, and a container alias.
 *
 * @spec exclude bootstrap plumbing: keeps the old names of moved classes loading, not a capability of its own
 */
final class ClassAliasMapJson {

	/**
	 * Constructor.
	 *
	 * @param string $path The JSON file.
	 */
	public function __construct(
		private readonly string $path,
	) {
	}//end __construct()

	/**
	 * The entries of the map file. A missing file is an empty map; a malformed one throws.
	 *
	 * @return array<string, array{class: string, eager: bool, service: bool}> Old name => entry.
	 *
	 * @throws UnexpectedValueException When the file is not a valid map.
	 *
	 * @spec exclude bootstrap plumbing: keeps the old names of moved classes loading, not a capability of its own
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
	 * The `aliases` object of the map file.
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
