<?php

/**
 * OpenRegister TemporalOperands
 *
 * Reads stored dates, fixed moments and date differences from calculation nodes.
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

use DateTimeImmutable;
use Exception;

/**
 * The operand side of a temporal query translation: which stored properties a
 * node reads, which fixed moment it stands for (`now` is the request's, bound
 * once), and which difference a dateDiff or diffDays node computes.
 *
 * @spec openspec/specs/computed-fields/spec.md#requirement-read-time-evaluation
 */
class TemporalOperands
{
	private const UNIT_SECONDS = ['weeks' => 604800, 'days' => 86400, 'hours' => 3600, 'minutes' => 60, 'seconds' => 1];

	private const PROPERTY_NAME = '/^[A-Za-z_][A-Za-z0-9_]*$/';

	/**
	 * @param DateTimeImmutable $now The request's current time.
	 */
	public function __construct(private readonly DateTimeImmutable $now)
	{
	}//end __construct()

	/**
	 * The difference a dateDiff or diffDays node computes, or null.
	 *
	 * @param mixed $node The node.
	 *
	 * @return DateDifference|null
	 *
	 * @spec openspec/specs/computed-fields/spec.md#requirement-read-time-evaluation
	 */
	public function difference(mixed $node): ?DateDifference
	{
		return match ($this->operatorOf(node: $node)) {
			'diffDays' => $this->diffDays(args: $this->listOf(args: $node['diffDays'])),
			'dateDiff' => $this->dateDiff(args: $node['dateDiff']),
			default => null,
		};
	}//end difference()

	/**
	 * The stored properties a node reads: a plain property or a coalesce of them; null otherwise.
	 *
	 * @param mixed $node The node.
	 *
	 * @return list<string>|null
	 *
	 * @spec openspec/specs/computed-fields/spec.md#requirement-read-time-evaluation
	 */
	public function columns(mixed $node): ?array
	{
		$node = $this->selfReference(node: $node);

		return match ($this->operatorOf(node: $node)) {
			'prop' => $this->plainProperty(property: $this->listOf(args: $node['prop'])[0] ?? null),
			'coalesce' => $this->coalesced(args: $this->listOf(args: $node['coalesce'])),
			default => null,
		};
	}//end columns()

	/**
	 * The fixed moment a node stands for (now or a literal date), or null.
	 *
	 * @param mixed $node The node.
	 *
	 * @return DateTimeImmutable|null
	 *
	 * @spec openspec/specs/computed-fields/spec.md#requirement-read-time-evaluation
	 */
	public function moment(mixed $node): ?DateTimeImmutable
	{
		$operator = $this->operatorOf(node: $node);
		if ($node === 'now' || $operator === 'now') {
			return $this->now;
		}

		return $this->dateLiteral(literal: match ($operator) {
			'lit' => $node['lit'],
			default => $node,
		});
	}//end moment()

	/**
	 * The operator of a one-key expression node, or '' for anything else.
	 *
	 * @param mixed $node The node.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/computed-fields/spec.md#requirement-read-time-evaluation
	 */
	public function operatorOf(mixed $node): string
	{
		if (is_array($node) === false || count($node) !== 1 || array_is_list($node) === true) {
			return '';
		}

		return (string) array_key_first($node);
	}//end operatorOf()

	/**
	 * Operator arguments as a list; a single argument becomes a list of one.
	 *
	 * @param mixed $args The arguments.
	 *
	 * @return list<mixed>
	 *
	 * @spec openspec/specs/computed-fields/spec.md#requirement-read-time-evaluation
	 */
	public function listOf(mixed $args): array
	{
		if (is_array($args) === true && array_is_list($args) === true) {
			return $args;
		}

		if ($args === null) {
			return [];
		}

		return [$args];
	}//end listOf()

	/**
	 * diffDays(later, earlier): whole days, rounded down.
	 *
	 * @param list<mixed> $args The two operands.
	 *
	 * @return DateDifference|null
	 */
	private function diffDays(array $args): ?DateDifference
	{
		if (count($args) !== 2) {
			return null;
		}

		return $this->sides(pair: [$args[1], $args[0]], unit: new DifferenceUnit(seconds: 86400, truncates: false));
	}//end diffDays()

	/**
	 * dateDiff({from, to, unit}): whole units, truncated toward zero; months and years have no fixed length.
	 *
	 * @param mixed $args The dict argument.
	 *
	 * @return DateDifference|null
	 */
	private function dateDiff(mixed $args): ?DateDifference
	{
		if (is_array($args) === false || is_string($args['unit'] ?? null) === false) {
			return null;
		}

		$seconds = self::UNIT_SECONDS[$args['unit']] ?? null;
		if ($seconds === null) {
			return null;
		}

		return $this->sides(
			pair: [$args['from'] ?? null, $args['to'] ?? null],
			unit: new DifferenceUnit(seconds: $seconds, truncates: true)
		);
	}//end dateDiff()

	/**
	 * Which side of a from/to pair is stored and which is fixed, or null.
	 *
	 * @param array{mixed, mixed} $pair The from and to operands.
	 * @param DifferenceUnit      $unit The unit.
	 *
	 * @return DateDifference|null
	 */
	private function sides(array $pair, DifferenceUnit $unit): ?DateDifference
	{
		foreach ([[$pair[1], $pair[0], false], [$pair[0], $pair[1], true]] as [$stored, $fixed, $columnIsFrom]) {
			$columns = $this->columns(node: $stored);
			$anchor  = $this->moment(node: $fixed);
			if ($columns !== null && $anchor !== null) {
				return new DateDifference(
					sides: ['properties' => $columns, 'anchor' => $anchor, 'columnIsFrom' => $columnIsFrom],
					unit: $unit
				);
			}
		}

		return null;
	}//end sides()

	/**
	 * Turn the string form "@self.dueDate" into a prop node.
	 *
	 * @param mixed $node The node.
	 *
	 * @return mixed
	 */
	private function selfReference(mixed $node): mixed
	{
		if (is_string($node) === true && str_starts_with($node, '@self.') === true) {
			return ['prop' => substr($node, 6)];
		}

		return $node;
	}//end selfReference()

	/**
	 * The properties of a coalesce, or null when one operand is not a stored property.
	 *
	 * @param list<mixed> $args The operands.
	 *
	 * @return list<string>|null
	 */
	private function coalesced(array $args): ?array
	{
		$columns = array_map(fn (mixed $child): ?array => $this->columns(node: $child), $args);
		if ($columns === [] || in_array(null, $columns, true) === true) {
			return null;
		}

		return array_values(array_unique(array_merge(...$columns)));
	}//end coalesced()

	/**
	 * A property name as a one-column list, or null for paths and references.
	 *
	 * @param mixed $property The prop operand.
	 *
	 * @return list<string>|null
	 */
	private function plainProperty(mixed $property): ?array
	{
		if (is_string($property) === false || preg_match(self::PROPERTY_NAME, $property) !== 1) {
			return null;
		}

		return [$property];
	}//end plainProperty()

	/**
	 * A literal ISO date, or null.
	 *
	 * @param mixed $literal The literal.
	 *
	 * @return DateTimeImmutable|null
	 */
	private function dateLiteral(mixed $literal): ?DateTimeImmutable
	{
		if (is_string($literal) === false || preg_match('/^\d{4}-\d{2}-\d{2}/', $literal) !== 1) {
			return null;
		}

		try {
			return new DateTimeImmutable($literal);
		} catch (Exception) {
			return null;
		}
	}//end dateLiteral()
}//end class
