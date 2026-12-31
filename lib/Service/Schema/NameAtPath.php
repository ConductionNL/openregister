<?php

/**
 * A word being looked for, and the dotted path where the search stands.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schema;

/**
 * The word a rename preview looks for, at one dotted path of a document.
 *
 * @spec openspec/changes/archive/2026-12-05-modelling-rename-without-loss/tasks.md#1.2
 */
final readonly class NameAtPath {

	/**
	 * Constructor.
	 *
	 * @param string $name The word.
	 * @param string $path The dotted path, `$` for the document itself.
	 */
	public function __construct(
		public string $name,
		public string $path='$',
	) {
	}//end __construct()

	/**
	 * The same word, one key deeper.
	 *
	 * @param int|string $key The array key.
	 *
	 * @return self
	 *
	 * @spec openspec/changes/archive/2026-12-05-modelling-rename-without-loss/tasks.md#1.2
	 */
	public function child(int|string $key): self {
		return new self(name: $this->name, path: $this->path . '.' . $key);
	}//end child()

	/**
	 * Whether an array key is the word itself.
	 *
	 * @param int|string $key The array key.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-12-05-modelling-rename-without-loss/tasks.md#1.2
	 */
	public function isKey(int|string $key): bool {
		return (string) $key === $this->name;
	}//end isKey()
}//end class
