<?php

/**
 * SearchedSchema: the schema and register a search is made over.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

/**
 * The schema reference and the register of a search, as the request gave them.
 *
 * Both travel together through every step that reads a request parameter by the
 * schema's own declaration (its object source, its `filter` property, its fields).
 */
final class SearchedSchema {

	/**
	 * Constructor.
	 *
	 * @param int|string|array|null $schema   The schema, or schemas, searched.
	 * @param int|string|array|null $register The searched register; a schema slug resolves among its schemas first.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly int|string|array|null $schema,
		public readonly int|string|array|null $register,
	) {
	}//end __construct()
}//end class
