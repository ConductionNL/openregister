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
		if (is_numeric(trim($value)) === false || is_numeric(trim($bound)) === false) {
			return null;
		}

		return ((float)$value <=> (float)$bound);
	}//end compareNumbers()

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
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.1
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
