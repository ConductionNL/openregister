<?php

/**
 * OpenRegister ValueRangeConstraint
 *
 * Component sh:minExclusive, sh:minInclusive, sh:maxExclusive and sh:maxInclusive.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Shacl\Constraint
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Shacl\Constraint;


use EasyRdf\Literal;
use EasyRdf\Resource;
use DateTimeImmutable;
use DateTimeZone;
use Exception;
use InvalidArgumentException;

/**
 * The four value range components; one instance per component.
 *
 * A value node compares with the bound when both are numbers (any XSD
 * numeric type), or both have the same date, time or string datatype, which
 * compare by their lexical forms. A value that cannot be compared with the
 * bound is a result, as the recommendation asks.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.4
 */
final class ValueRangeConstraint implements ConstraintComponent {

	private const XSD = 'http://www.w3.org/2001/XMLSchema#';

	/**
	 * Each component with the comparison outcomes (-1, 0, 1 of value against bound) that pass.
	 */
	private const PASSING = [
		'minExclusive' => [1],
		'minInclusive' => [0, 1],
		'maxExclusive' => [-1],
		'maxInclusive' => [-1, 0],
	];

	private const NUMERIC = [
		'decimal', 'integer', 'double', 'float', 'long', 'int', 'short', 'byte', 'nonNegativeInteger', 'positiveInteger',
		'nonPositiveInteger', 'negativeInteger', 'unsignedLong', 'unsignedInt', 'unsignedShort', 'unsignedByte',
	];

	private const ORDERED = ['date', 'dateTime', 'time', 'gYear', 'gYearMonth', 'string'];

	/**
	 * Constructor.
	 *
	 * @param string $parameter One of minExclusive, minInclusive, maxExclusive, maxInclusive.
	 *
	 * @throws InvalidArgumentException For any other name.
	 */
	public function __construct(
		private readonly string $parameter,
	) {
		if (isset(self::PASSING[$parameter]) === false) {
			throw new InvalidArgumentException(message: 'Unknown value range parameter "'.$parameter.'".');
		}
	}//end __construct()

	/**
	 * {@inheritDoc}
	 *
	 * @return string
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	#[\Override]
	public function iri(): string {
		return 'http://www.w3.org/ns/shacl#'.ucfirst($this->parameter).'ConstraintComponent';
	}//end iri()

	/**
	 * {@inheritDoc}
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	#[\Override]
	public function parameters(): array {
		return ['http://www.w3.org/ns/shacl#'.$this->parameter];
	}//end parameters()

	/**
	 * {@inheritDoc}
	 *
	 * @param ConstraintInput                                  $input      The data graph, the focus node and its value nodes.
	 * @param array<string, array<int, array<string, string>>> $parameters The parameter values.
	 *
	 * @return array<int, Resource|Literal|null>
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	#[\Override]
	public function validate(ConstraintInput $input, array $parameters): array {
		$bound   = ($parameters[$this->parameters()[0]][0] ?? []);
		$passing = self::PASSING[$this->parameter];

		return array_values(
			array_filter(
				$input->values(),
				fn (Resource|Literal $value): bool => in_array($this->compare(value: $value, bound: $bound), $passing, true) === false
			)
		);
	}//end validate()

	/**
	 * Compare a value node with the bound: -1, 0, 1, or null when they do not compare.
	 *
	 * @param Resource|Literal      $value The value node.
	 * @param array<string, string> $bound The bound as an RDF/PHP term.
	 *
	 * @return int|null
	 */
	private function compare(Resource|Literal $value, array $bound): ?int {
		$kind = $this->sharedKind(value: $value, bound: $bound);
		if ($kind === null) {
			return null;
		}

		return $this->compareAs(kind: $kind, pair: [(string)$value->toRdfPhp()['value'], (string)$bound['value']]);
	}//end compare()

	/**
	 * The kind a literal value and the bound share, or null when they are not comparable.
	 *
	 * @param Resource|Literal     $value The value node.
	 * @param array<string, mixed> $bound The bound as an RDF/PHP term.
	 *
	 * @return string|null `number`, `date`, `dateTime`, `time`, another ordered kind, or null.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	private function sharedKind(Resource|Literal $value, array $bound): ?string {
		if ($value instanceof Resource || ($bound['type'] ?? '') !== 'literal') {
			return null;
		}

		$kind = $this->kindOf(datatype: ($value->toRdfPhp()['datatype'] ?? self::XSD.'string'));
		if ($kind === null || $kind !== $this->kindOf(datatype: ($bound['datatype'] ?? self::XSD.'string'))) {
			return null;
		}

		return $kind;
	}//end sharedKind()

	/**
	 * Compare two lexical forms of one kind.
	 *
	 * @param string                      $kind The shared kind.
	 * @param array{0: string, 1: string} $pair The value's and the bound's lexical forms.
	 *
	 * @return int|null -1, 0 or 1, or null when they cannot be compared.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	private function compareAs(string $kind, array $pair): ?int {
		if ($kind === 'number') {
			return $this->compareNumbers(value: $pair[0], bound: $pair[1]);
		}

		if (in_array($kind, ['date', 'dateTime', 'time'], true) === true) {
			return $this->compareTemporal(pair: $pair, kind: $kind);
		}

		return (strcmp($pair[0], $pair[1]) <=> 0);
	}//end compareAs()

	/**
	 * Compare two numeric lexical forms; a malformed one does not compare.
	 *
	 * Both are compared as PHP floats, so two decimals that differ only beyond
	 * double precision (about 15 to 17 significant digits) compare as equal.
	 * Register data rarely carries such values; an exact decimal comparison
	 * would need bcmath.
	 *
	 * @param string $value The value's lexical form.
	 * @param string $bound The bound's lexical form.
	 *
	 * @return int|null
	 */
	private function compareNumbers(string $value, string $bound): ?int {
		if (is_numeric(trim($value)) === false || is_numeric(trim($bound)) === false) {
			return null;
		}

		return ((float)$value <=> (float)$bound);
	}//end compareNumbers()

	/**
	 * Compare two dates, date-times or times; a zoned and an unzoned form are not comparable.
	 *
	 * @param array{0: string, 1: string} $pair The value's and the bound's lexical forms.
	 * @param string                      $kind `date`, `dateTime` or `time`.
	 *
	 * @return int|null -1, 0 or 1, or null when they cannot be compared.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	private function compareTemporal(array $pair, string $kind): ?int {
		if (self::zoned(lexical: $pair[0]) !== self::zoned(lexical: $pair[1])) {
			return null;
		}

		$left  = self::instant(lexical: $pair[0], kind: $kind);
		$right = self::instant(lexical: $pair[1], kind: $kind);
		if ($left === null || $right === null) {
			return null;
		}

		return ($left <=> $right);
	}//end compareTemporal()

	/**
	 * Whether a temporal lexical form carries a time zone.
	 *
	 * @param string $lexical The lexical form.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	private static function zoned(string $lexical): bool {
		return preg_match('/(Z|[+-]\d{2}:\d{2})$/', $lexical) === 1;
	}//end zoned()

	/**
	 * A temporal lexical form as an instant, read in UTC; a time is placed on a fixed day.
	 *
	 * @param string $lexical The lexical form.
	 * @param string $kind    `date`, `dateTime` or `time`.
	 *
	 * @return DateTimeImmutable|null Null when the form does not parse.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	private static function instant(string $lexical, string $kind): ?DateTimeImmutable {
		$prefix = '';
		if ($kind === 'time') {
			$prefix = '1972-12-31T';
		}

		try {
			return new DateTimeImmutable($prefix.$lexical, new DateTimeZone('UTC'));
		} catch (Exception) {
			return null;
		}
	}//end instant()

	/**
	 * What a datatype compares as: "number", the ordered type's local name, or null.
	 *
	 * @param string $datatype The datatype IRI.
	 *
	 * @return string|null
	 */
	private function kindOf(string $datatype): ?string {
		$local = str_replace(self::XSD, '', $datatype);
		if (in_array($local, self::NUMERIC, true) === true) {
			return 'number';
		}

		if (in_array($local, self::ORDERED, true) === true && str_starts_with($datatype, self::XSD) === true) {
			return $local;
		}

		return null;
	}//end kindOf()
}//end class
