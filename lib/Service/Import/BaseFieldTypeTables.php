<?php

/**
 * BaseFieldTypeTables: the field-type tables a base reader keeps in a json file beside it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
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

namespace OCA\OpenRegister\Service\Import;

/**
 * Reads `<source>-field-types.json` once per instance.
 *
 * `computed` lists the source's field types without a stored value of their own, which are not read
 * as columns; `types` maps the source's field types to the neutral BaseColumn type they read as.
 * Any other type reads as a string.
 */
class BaseFieldTypeTables {

	/**
	 * The tables this instance has read, by source.
	 *
	 * @var array<string, array{computed: list<string>, types: array<string, string>}>
	 */
	private array $read = [];

	/**
	 * The field-type tables of one source.
	 *
	 * @param string $source The source name, the part of the file name before `-field-types.json`.
	 *
	 * @return array{computed: list<string>, types: array<string, string>} The tables.
	 */
	public function of(string $source): array {
		$this->read[$source] ??= json_decode((string) file_get_contents(__DIR__ . '/' . $source . '-field-types.json'), true, 3, JSON_THROW_ON_ERROR);

		return $this->read[$source];
	}//end of()
}//end class
