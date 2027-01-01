<?php

/**
 * TableQuery
 *
 * One page or count read of one register+schema magic table: the table
 * searched and the request query it is read with.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Handler
 * @package   OCA\OpenRegister\Db\MagicMapper
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

/**
 * The request query of a table read together with the table it reads, so the
 * steps that shape the read's SQL (root scope, columns and order, reference
 * order joins) take the read and the query builder alone.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-ordering-on-a-field-of-a-referenced-object
 */
final class TableQuery
{

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $query       The request query.
	 * @param TableSearch          $tableSearch The register, schema and table read.
	 */
	public function __construct(
		public readonly array $query,
		public readonly TableSearch $tableSearch,
	) {
	}//end __construct()
}//end class
