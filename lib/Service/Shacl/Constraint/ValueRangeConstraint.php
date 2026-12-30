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


use EasyRdf\Graph;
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
	 * @param Graph                                            $data       The data graph.
	 * @param Resource|Literal                                 $focus      The focus node.
	 * @param array<int, Resource|Literal>                     $values     The value nodes.
	 * @param array<string, array<int, array<string, string>>> $parameters The parameter values.
	 *
	 * @return array<int, Resource|Literal|null>
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	#[\Override]
	public function validate(Graph $data, Resource|Literal $focus, array $values, array $parameters): array {
		$bound   = ($parameters[$this->parameters()[0]][0] ?? []);
		$passing = self::PASSING[$this->parameter];

		return array_values(
			array_filter(
				$values,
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
		if ($value instanceof Resource || ($bound['type'] ?? '') !== 'literal') {
			return null;
		}

		$term = $value->toRdfPhp();
		$kind = $this->kindOf(datatype: ($term['datatype'] ?? self::XSD.'string'));
		if ($kind === null || $kind !== $this->kindOf(datatype: ($bound['datatype'] ?? self::XSD.'string'))) {
			return null;
		}

		if ($kind === 'number') {
			return $this->compareNumbers(value: (string)$term['value'], bound: (string)$bound['value']);
		}

		if (in_array($kind, ['date', 'dateTime', 'time'], true) === true) {
			return $this->compareTemporal(value: (string)$term['value'], bound: (string)$bound['value'], kind: $kind);
		}

		return (strcmp((string)$term['value'], (string)$bound['value']) <=> 0);
	}//end compare()

	/**
	 * Compare two numeric lexical forms; a malformed one does not compare.
	 *
	 * Two plain decimal forms (digits with an optional sign and fraction, the
	 * lexical space of xsd:decimal and the integer types) are compared exactly,
	 * digit by digit, so decimals that differ only beyond double precision still
	 * order correctly. Anything else numeric (an exponent, INF) is compared as a
	 * PHP float, as xsd:double and xsd:float are.
	 *
	 * @param string $value The value's lexical form.
	 * @param string $bound The bound's lexical form.
	 *
	 * @return int|null
	 */
	private function compareNumbers(string $value, string $bound): ?int {
		$value = trim($value);
		$bound = trim($bound);
		if (is_numeric($value) === false || is_numeric($bound) === false) {
			return null;
		}

		$plain = '/^[+-]?(\d+(\.\d*)?|\.\d+)$/';
		if (preg_match($plain, $value) === 1 && preg_match($plain, $bound) === 1) {
			return $this->compareDecimals(value: $value, bound: $bound);
		}

		return ((float)$value <=> (float)$bound);
	}//end compareNumbers()

	/**
	 * Compare two plain decimal lexical forms exactly: -1, 0 or 1.
	 *
	 * @param string $value The value, matching [+-]?digits[.digits].
	 * @param string $bound The bound, matching [+-]?digits[.digits].
	 *
	 * @return int
	 */
	private function compareDecimals(string $value, string $bound): int {
		[$valueSign, $valueDigits] = $this->splitDecimal(lexical: $value);
		[$boundSign, $boundDigits] = $this->splitDecimal(lexical: $bound);

		if ($valueSign !== $boundSign) {
			return ($valueSign <=> $boundSign);
		}

		$width = max(strlen($valueDigits[0]), strlen($boundDigits[0]));
		$scale = max(strlen($valueDigits[1]), strlen($boundDigits[1]));
		$left  = str_pad($valueDigits[0], $width, '0', STR_PAD_LEFT).str_pad($valueDigits[1], $scale, '0');
		$right = str_pad($boundDigits[0], $width, '0', STR_PAD_LEFT).str_pad($boundDigits[1], $scale, '0');

		return ((strcmp($left, $right) <=> 0) * $valueSign);
	}//end compareDecimals()

	/**
	 * Split a plain decimal into its sign (-1, 0 or 1) and its integer and fraction digits without padding zeros.
	 *
	 * @param string $lexical The decimal, matching [+-]?digits[.digits].
	 *
	 * @return array{0: int, 1: array{0: string, 1: string}}
	 */
	private function splitDecimal(string $lexical): array {
		$sign = 1;
		if (str_starts_with($lexical, '-') === true) {
			$sign = -1;
		}

		$parts    = explode('.', ltrim($lexical, '+-'), 2);
		$integer  = ltrim($parts[0], '0');
		$fraction = rtrim(($parts[1] ?? ''), '0');
		if ($integer === '' && $fraction === '') {
			return [0, ['', '']];
		}

		return [$sign, [$integer, $fraction]];
	}//end splitDecimal()

	/**
	 * Compare two dates, times or dateTimes on the timeline. A value with a
	 * timezone and one without do not compare (XSD leaves the order open), so
	 * they give null.
	 *
	 * @param string $value The value's lexical form.
	 * @param string $bound The bound's lexical form.
	 * @param string $kind  date, dateTime or time.
	 *
	 * @return int|null
	 */
	private function compareTemporal(string $value, string $bound, string $kind): ?int {
		$zone = '/(Z|[+-]\d{2}:\d{2})$/';
		if ((preg_match($zone, $value) === 1) !== (preg_match($zone, $bound) === 1)) {
			return null;
		}

		$prefix = '';
		if ($kind === 'time') {
			$prefix = '1972-12-31T';
		}

		try {
			$utc   = new DateTimeZone('UTC');
			$left  = new DateTimeImmutable($prefix.$value, $utc);
			$right = new DateTimeImmutable($prefix.$bound, $utc);
		} catch (Exception) {
			return null;
		}

		return ($left <=> $right);
	}//end compareTemporal()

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
