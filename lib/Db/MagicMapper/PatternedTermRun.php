<?php

/**
 * PatternedTermRun
 *
 * One full-text search with the bound pattern its property predicates compare with.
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

use OCP\DB\QueryBuilder\IParameter;

/**
 * A full-text search (ADR-011 Rule 3, run object) together with the bound
 * pattern a property predicate compares with: the `%term%` substring
 * pattern, or the column pattern a property's match type narrows it to.
 * It never leaves MagicSearchHandler.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final class PatternedTermRun
{
	/**
	 * Constructor.
	 *
	 * @param SearchTermRun     $run     The search: filter pass and leaf scope.
	 * @param IParameter|string $pattern The bound pattern.
	 */
	public function __construct(
		public readonly SearchTermRun $run,
		public readonly IParameter|string $pattern,
	) {
	}//end __construct()
}//end class
