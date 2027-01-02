<?php

/**
 * OpenRegister LiteralOrder
 *
 * The order of two RDF literals, shared by the value range and the property pair components.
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

use DateTimeImmutable;
use DateTimeZone;
use EasyRdf\Literal;
use EasyRdf\Resource;
use Exception;

/**
 * Compares a value node with a bound term in the SPARQL operator order.
 *
 * Two terms compare when both are numbers (any XSD numeric type), or both
 * have the same date, time or string datatype; dates and times compare only
 * when both or neither carry a time zone. Anything else is incomparable.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-3.1
 */
final class LiteralOrder {

	/**
	 * The XSD namespace.
	 */
	private const XSD = 'http://www.w3.org/2001/XMLSchema#';

	/**
	 * The XSD numeric types, which all compare as numbers.
	 */
	private const NUMERIC = [
		'decimal', 'integer', 'double', 'float', 'long', 'int', 'short', 'byte', 'nonNegativeInteger', 'positiveInteger',
		'nonPositiveInteger', 'negativeInteger', 'unsignedLong', 'unsignedInt', 'unsignedShort', 'unsignedByte',
	];

	/**
	 * The XSD types that compare only with their own type.
	 */
	private const ORDERED = ['date', 'dateTime', 'time', 'gYear', 'gYearMonth', 'string'];

	/**
	 * Compare a value node with the bound: -1, 0, 1, or null when they do not compare.
	 *
	 * @param Resource|Literal      $value The value node.
	 * @param array<string, string> $bound The bound as an RDF/PHP term.
	 *
	 * @return int|null
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.1
	 */
	public function compare(Resource|Literal $value, array $bound): ?int {
		if ($value instanceof Resource || ($bound['type'] ?? '') !== 'literal') {
			return null;
		}

		return $this->compareTerms(term: $value->toRdfPhp(), bound: $bound);
	}//end compare()

	/**
	 * Compare two literal terms of a kind they share: -1, 0, 1, or null when they do not compare.
	 *
	 * @param array<string, string> $term  The value node as an RDF/PHP term.
	 * @param array<string, string> $bound The bound as an RDF/PHP term.
	 *
	 * @return int|null
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.1
	 */
	private function compareTerms(array $term, array $bound): ?int {
		$kind  = $this->sharedKind(term: $term, bound: $bound);
		$left  = (string)$term['value'];
		$right = (string)$bound['value'];

		return match ($kind) {
			null => null,
			'number' => $this->compareNumbers(value: $left, bound: $right),
			'date', 'dateTime', 'time' => $this->compareTemporal(
				value: $this->onTimeline(lexical: $left, kind: $kind),
				bound: $this->onTimeline(lexical: $right, kind: $kind)
			),
			default => (strcmp($left, $right) <=> 0),
		};
	}//end compareTerms()

	/**
	 * What both terms compare as, or null when they do not compare with each other.
	 *
	 * @param array<string, string> $term  The value node as an RDF/PHP term.
	 * @param array<string, string> $bound The bound as an RDF/PHP term.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.1
	 */
	private function sharedKind(array $term, array $bound): ?string {
		$kind = $this->kindOf(datatype: ($term['datatype'] ?? self::XSD.'string'));
		if ($kind !== $this->kindOf(datatype: ($bound['datatype'] ?? self::XSD.'string'))) {
			return null;
		}

		return $kind;
	}//end sharedKind()

	/**
	 * A lexical date, time or dateTime as a parseable point on the timeline: a time gets a fixed date in front.
	 *
	 * @param string $lexical The lexical form.
	 * @param string $kind    date, dateTime or time.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.1
	 */
	private function onTimeline(string $lexical, string $kind): string {
		if ($kind === 'time') {
			return '1972-12-31T'.$lexical;
		}

		return $lexical;
	}//end onTimeline()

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
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.1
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
	 * Compare two plain decimal lexical forms exactly: -1, 0 or 1. Decimals
	 * that differ only beyond double precision still order correctly.
	 *
	 * @param string $value The value's lexical form.
	 * @param string $bound The bound's lexical form.
	 *
	 * @return int
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.1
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
	 * @param string $lexical The plain decimal lexical form.
	 *
	 * @return array{0: int, 1: array{0: string, 1: string}}
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.1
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
	 * @param string $value The value's lexical form, on the timeline.
	 * @param string $bound The bound's lexical form, on the timeline.
	 *
	 * @return int|null
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.1
	 */
	private function compareTemporal(string $value, string $bound): ?int {
		$zone = '/(Z|[+-]\d{2}:\d{2})$/';
		if ((preg_match($zone, $value) === 1) !== (preg_match($zone, $bound) === 1)) {
			return null;
		}

		try {
			$utc   = new DateTimeZone('UTC');
			$left  = new DateTimeImmutable($value, $utc);
			$right = new DateTimeImmutable($bound, $utc);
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
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.1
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
