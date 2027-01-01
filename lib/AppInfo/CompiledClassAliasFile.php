<?php

/**
 * CompiledClassAliasFile: the generated PHP copy of appinfo/class-aliases.json.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category AppInfo
 * @package  OCA\OpenRegister\AppInfo
 *
 * @author	Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\AppInfo;

/**
 * The compiled alias map, read only while it was generated from its JSON file (same size).
 *
 * A JSON file edited after the last generation nearly always changes size; the map is then read from
 * the JSON, and tests/Unit/Architecture/ClassAliasStubTest fails until the generator runs again.
 *
 * @spec exclude App bootstrap plumbing; the class-alias contract is pinned by ClassAliasStubTest.
 */
final class CompiledClassAliasFile {
	/**
	 * Name both files.
	 *
	 * @param string $jsonPath     The JSON file.
	 * @param string $compiledPath The generated PHP file.
	 */
	public function __construct(
		private readonly string $jsonPath,
		private readonly string $compiledPath,
	) {
	}//end __construct()

	/**
	 * The compiled entries, or null when the compiled file is absent, malformed or stale.
	 *
	 * @return array<string, array{class: string, eager: bool, service: bool}>|null
	 *
	 * @spec exclude App bootstrap plumbing.
	 */
	public function entries(): ?array {
		if (is_file($this->compiledPath) === false) {
			return null;
		}

		$compiled = include $this->compiledPath;
		if ($this->isCurrent(compiled: $compiled) === false) {
			return null;
		}

		return $compiled['entries'];
	}//end entries()

	/**
	 * Whether the included value is a compiled map generated from the JSON file as it is now.
	 *
	 * @param mixed $compiled What the compiled file returned.
	 *
	 * @return bool
	 */
	private function isCurrent(mixed $compiled): bool {
		if (is_array($compiled) === false || is_array($compiled['entries'] ?? null) === false) {
			return false;
		}

		return is_file($this->jsonPath) === true && ($compiled['jsonSize'] ?? null) === filesize($this->jsonPath);
	}//end isCurrent()
}//end class
