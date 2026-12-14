<?php

/**
 * OpenRegister referenced row join
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Query
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Query;

use OCA\OpenRegister\Db\Schema;

/**
 * How the referenced row of a forward filter is joined onto the outer query.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final class ReferencedRowJoin {
	/**
	 * Constructor.
	 *
	 * @param RelatedRowFilter $filter     The forward filter: reference property and the one field.
	 * @param Schema           $referenced The referenced schema.
	 * @param string           $alias      The alias of the joined row.
	 * @param string           $joinType   'leftJoin' (an order keeps every object) or 'innerJoin' (a facet).
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function __construct(
		public readonly RelatedRowFilter $filter,
		public readonly Schema $referenced,
		public readonly string $alias,
		public readonly string $joinType,
	) {
	}//end __construct()
}//end class
