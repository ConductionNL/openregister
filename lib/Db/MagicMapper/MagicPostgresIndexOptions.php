<?php

/**
 * MagicPostgresIndexOptions: the optional settings of the PostgreSQL index creator.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

/**
 * The folded-expression probe and the text search configuration, both optional.
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */
final class MagicPostgresIndexOptions {

	/**
	 * Constructor.
	 *
	 * @param MagicUnaccentProbe|null $unaccent         Says whether the folded expression exists; asked of the connection when null.
	 * @param string|null             $textSearchConfig The text search configuration `_search` stems with, or null for no stemmed-match index.
	 */
	public function __construct(
		public readonly ?MagicUnaccentProbe $unaccent = null,
		public readonly ?string $textSearchConfig = null,
	) {
	}//end __construct()
}//end class
