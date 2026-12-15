<?php

/**
 * PropertyMatchTypesInterface: the match types a property may declare.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * The match types of a property's search profile (a role of PropertySearchProfileInterface).
 */
interface PropertyMatchTypesInterface {

	/**
	 * The term has to equal the value.
	 */
	public const MATCH_EXACT = 'exact';

	/**
	 * The value has to start with the term.
	 */
	public const MATCH_PREFIX = 'prefix';

	/**
	 * The field is filtered by a lower and an upper bound, not by a term.
	 */
	public const MATCH_RANGE = 'range';

	/**
	 * Near enough counts, through pg_trgm similarity.
	 */
	public const MATCH_FUZZY = 'fuzzy';

	/**
	 * The term may appear anywhere in the value. The historical behaviour.
	 */
	public const MATCH_FULLTEXT = 'fulltext';

	/**
	 * Every match type a property may declare.
	 *
	 * @var string[]
	 */
	public const MATCH_TYPES = [self::MATCH_EXACT, self::MATCH_PREFIX, self::MATCH_RANGE, self::MATCH_FUZZY, self::MATCH_FULLTEXT];
}//end interface
