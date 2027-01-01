<?php

/**
 * OpenRegister TemporalPredicate
 *
 * A filter on a temporal calculation, rewritten as a condition on stored columns.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Calculation\Query
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Calculation\Query;

/**
 * A condition the object list query applies to stored columns. Four kinds:
 *
 * - `compare`: the first non-null of `properties` against the moment in
 *   `value` with `operator` (<, <=, >, >=). A missing date never matches.
 * - `equals`: the one property in `properties` equals the literal `value`.
 * - `all`: every one of `children` holds.
 * - `not`: the one child does not hold. Because a missing date never matches
 *   a comparison, `not` keeps the rows whose date is null, as the evaluator does.
 *
 * @spec openspec/specs/computed-fields/spec.md#requirement-read-time-evaluation
 */
class TemporalPredicate
{
	/**
	 * The columns the condition reads.
	 *
	 * @var list<string>
	 */
	public readonly array $properties;

	/**
	 * The comparison operator, for compare.
	 *
	 * @var string|null
	 */
	public readonly ?string $operator;

	/**
	 * The moment (compare) or the literal (equals).
	 *
	 * @var mixed
	 */
	public readonly mixed $value;

	/**
	 * The operands of all and not.
	 *
	 * @var list<TemporalPredicate>
	 */
	public readonly array $children;

	/**
	 * Build a condition.
	 *
	 * @param string                                                                         $kind  One of compare, equals, all, not.
	 * @param array{properties?: list<string>, operator?: string, value?: mixed, children?: list<self>} $parts The parts.
	 */
	public function __construct(public readonly string $kind, array $parts)
	{
		$this->properties = $parts['properties'] ?? [];
		$this->operator   = $parts['operator'] ?? null;
		$this->value      = $parts['value'] ?? null;
		$this->children   = $parts['children'] ?? [];
	}//end __construct()
}//end class
