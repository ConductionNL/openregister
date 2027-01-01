<?php

/**
 * OpenRegister TemporalPredicateSql
 *
 * Writes a translated temporal filter or sort as SQL on a magic table.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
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

namespace OCA\OpenRegister\Db\MagicMapper;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use OCA\OpenRegister\Service\Calculation\Query\TemporalOrder;
use OCA\OpenRegister\Service\Calculation\Query\TemporalPredicate;
use OCA\OpenRegister\Service\DateTimeNormalizerInterface;
use OCP\DB\QueryBuilder\IQueryBuilder;

/**
 * Writes a TemporalPredicate or TemporalOrder as SQL on one query: the moment
 * of a comparison becomes a named parameter in the database's date format and
 * time zone, a coalesce of dates becomes COALESCE, and `not` keeps rows whose
 * date is null (a CASE, so it reads the same on PostgreSQL, MySQL and SQLite).
 *
 * @spec openspec/specs/computed-fields/spec.md#requirement-read-time-evaluation
 */
final class TemporalPredicateSql
{
	private const OPERATORS = ['<', '<=', '>', '>='];

	/**
	 * @param IQueryBuilder $qb     The query the condition goes into.
	 * @param Closure       $column Gives the quoted column of a property: fn (string $property): string.
	 */
	public function __construct(private readonly IQueryBuilder $qb, private readonly Closure $column)
	{
	}//end __construct()

	/**
	 * The SQL condition of a predicate.
	 *
	 * @param TemporalPredicate $predicate The predicate.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/computed-fields/spec.md#requirement-read-time-evaluation
	 */
	public function condition(TemporalPredicate $predicate): string
	{
		return match ($predicate->kind) {
			'compare' => $this->comparison(predicate: $predicate),
			'equals' => $this->columnOf(properties: $predicate->properties).' = '.(string) $this->qb->createNamedParameter($predicate->value),
			'all' => '('.implode(' AND ', array_map(fn (TemporalPredicate $child): string => $this->condition(predicate: $child), $predicate->children)).')',
			default => '(CASE WHEN '.$this->condition(predicate: $predicate->children[0]).' THEN 0 ELSE 1 END) = 1',
		};
	}//end condition()

	/**
	 * Order the query on the stored dates of a translated sort.
	 *
	 * @param TemporalOrder $order The sort.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/computed-fields/spec.md#requirement-read-time-evaluation
	 */
	public function orderBy(TemporalOrder $order): void
	{
		$this->qb->addOrderBy($this->columnOf(properties: $order->properties), $order->direction);
	}//end orderBy()

	/**
	 * A comparison of the stored date with a moment.
	 *
	 * @param TemporalPredicate $predicate The compare predicate.
	 *
	 * @return string
	 */
	private function comparison(TemporalPredicate $predicate): string
	{
		if (in_array($predicate->operator, self::OPERATORS, true) === false || ($predicate->value instanceof DateTimeImmutable) === false) {
			throw new InvalidArgumentException('A temporal comparison needs one of <, <=, >, >= and a moment.');
		}

		$moment = $predicate->value->setTimezone(new DateTimeZone(DateTimeNormalizerInterface::DATABASE_TIMEZONE));

		return $this->columnOf(properties: $predicate->properties).' '.$predicate->operator.' '
			.(string) $this->qb->createNamedParameter($moment->format(DateTimeNormalizerInterface::DATABASE_FORMAT));
	}//end comparison()

	/**
	 * One quoted column, or the COALESCE of several.
	 *
	 * @param list<string> $properties The properties.
	 *
	 * @return string
	 */
	private function columnOf(array $properties): string
	{
		$columns = array_map($this->column, $properties);
		if (count($columns) === 1) {
			return $columns[0];
		}

		return 'COALESCE('.implode(', ', $columns).')';
	}//end columnOf()
}//end class
