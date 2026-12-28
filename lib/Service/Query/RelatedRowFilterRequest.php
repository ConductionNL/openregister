<?php

/**
 * The request query the related-row filters are read from, and the schema `_ref` blocks are read against.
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

use OCA\OpenRegister\Db\Schema;

/**
 * The request query the related-row filters are read from, and the schema `_ref` blocks are read against.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final readonly class RelatedRowFilterRequest {

	/**
	 * Bundle the values.
	 *
	 * @param array<mixed> $query  The request query.
	 * @param Schema|null  $schema The schema being queried, which `_ref` blocks are read against.
	 */
	public function __construct(
		public array $query,
		public ?Schema $schema=null,
	) {
	}//end __construct()
}//end class
