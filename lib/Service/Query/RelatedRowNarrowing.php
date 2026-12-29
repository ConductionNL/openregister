<?php

/**
 * One related-row block and the related table it narrows the outer query over.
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
 * One related-row block and the related table it narrows the outer query over.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final readonly class RelatedRowNarrowing {

	/**
	 * Bundle the values.
	 *
	 * @param RelatedRowFilter $filter The block.
	 * @param RelatedRowSource $source The related schema, its table, its alias and its organisation scope.
	 */
	public function __construct(
		public RelatedRowFilter $filter,
		public RelatedRowSource $source,
	) {
	}//end __construct()
}//end class
