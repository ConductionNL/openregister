<?php
/**
 * PrivateViewCreatorInterface: saves a view only its owner sees.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Configuration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Configuration;

/**
 * Saves a private view over a stored query.
 *
 * The whole-base import (Configuration) asks for this when it brings a base's
 * record views along; Search keeps the views and answers, bound in Search's
 * own wiring.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
 */
interface PrivateViewCreatorInterface {

	/**
	 * Save a view only its owner sees.
	 *
	 * @param string               $name        The view's name.
	 * @param string               $description The view's description.
	 * @param array<string, mixed> $query       The stored query (registers, schemas, source, terms, facets).
	 * @param string               $owner       The user the view belongs to.
	 *
	 * @return int The saved view's id.
	 *
	 * @throws \Throwable When the view cannot be saved.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	public function createPrivateView(string $name, string $description, array $query, string $owner): int;
}//end interface
