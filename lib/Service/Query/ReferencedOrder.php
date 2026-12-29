<?php

/**
 * One ordering on a field of a referenced object: the reference and the alias its joined row carries.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Query
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Query;

/**
 * One ordering on a field of a referenced object: the reference and the alias its joined row carries.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final readonly class ReferencedOrder {

	/**
	 * Bundle the values.
	 *
	 * @param ReferencedField $reference The queried schema, the reference property and the referenced field.
	 * @param string          $alias     The alias of the joined row, unique within the query.
	 */
	public function __construct(
		public ReferencedField $reference,
		public string $alias,
	) {
	}//end __construct()
}//end class
