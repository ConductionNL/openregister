<?php

/**
 * OpenRegister DatatypeConstraint
 *
 * Component sh:datatype: each value node is a well-formed literal of the datatype.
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

/**
 * `sh:datatype`: a value node that is not a literal of the datatype, or whose
 * lexical form is not valid for it (`2026-13-40` as `xsd:date`), is a result.
 *
 * Numbers are lenient (decision 11): a JSON number becomes `xsd:integer` or
 * `xsd:double`, so an integer, decimal, double or float literal satisfies a
 * `xsd:decimal`, `xsd:double` or `xsd:float` constraint when its lexical form
 * is a number. Every other datatype is strict.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.4
 */
final class DatatypeConstraint implements ConstraintComponent {

	private const XSD = 'http://www.w3.org/2001/XMLSchema#';

	private const LANG_STRING = 'http://www.w3.org/1999/02/22-rdf-syntax-ns#langString';

	/**
	 * Lexical forms per XSD datatype; a datatype not listed accepts any form.
	 */
	private const LEXICAL = [
		'boolean'  => '/^(true|false|1|0)$/',
		'integer'  => '/^[+-]?\d+$/',
		'decimal'  => '/^[+-]?(\d+(\.\d*)?|\.\d+)$/',
		'double'   => '/^([+-]?(\d+(\.\d*)?|\.\d+)([eE][+-]?\d+)?|[+-]?INF|NaN)$/',
		'float'    => '/^([+-]?(\d+(\.\d*)?|\.\d+)([eE][+-]?\d+)?|[+-]?INF|NaN)$/',
		'date'     => '/^-?(\d{4,})-(\d{2})-(\d{2})(Z|[+-]\d{2}:\d{2})?$/',
		'dateTime' => '/^-?(\d{4,})-(\d{2})-(\d{2})T([01]\d|2[0-3]):[0-5]\d:[0-5]\d(\.\d+)?(Z|[+-]\d{2}:\d{2})?$/',
		'time'     => '/^([01]\d|2[0-3]):[0-5]\d:[0-5]\d(\.\d+)?(Z|[+-]\d{2}:\d{2})?$/',
		'gYear'    => '/^-?\d{4,}(Z|[+-]\d{2}:\d{2})?$/',
	];

	/**
	 * The XSD integer subtypes with their bounds; null is unbounded.
	 *
	 * `long` and the upper end of `unsignedLong` carry no bound here: their
	 * limits (2^63 and 2^64) lie beyond what the float comparison in inRange()
	 * can tell apart, so a value just past them is accepted rather than
	 * compared wrongly. Only the sign of an `unsignedLong` is checked.
	 */
	private const INTEGER_RANGES = [
		'byte'               => [-128, 127],
		'short'              => [-32768, 32767],
		'int'                => [-2147483648, 2147483647],
		'long'               => [null, null],
		'unsignedByte'       => [0, 255],
		'unsignedShort'      => [0, 65535],
		'unsignedInt'        => [0, 4294967295],
		'unsignedLong'       => [0, null],
		'nonNegativeInteger' => [0, null],
		'positiveInteger'    => [1, null],
		'nonPositiveInteger' => [null, 0],
		'negativeInteger'    => [null, -1],
	];

	/**
	 * The datatypes that satisfy each other for a JSON number.
	 */
	private const LENIENT = ['integer', 'decimal', 'double', 'float'];

	/**
	 * {@inheritDoc}
	 *
	 * @return string
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	#[\Override]
	public function iri(): string {
		return 'http://www.w3.org/ns/shacl#DatatypeConstraintComponent';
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
		return ['http://www.w3.org/ns/shacl#datatype'];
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
		$datatype = (string)($parameters[$this->parameters()[0]][0]['value'] ?? '');

		return array_values(array_filter($values, fn (Resource|Literal $value): bool => $this->satisfies(value: $value, datatype: $datatype) === false));
	}//end validate()

	/**
	 * Whether a value node is a well-formed literal of the datatype.
	 *
	 * @param Resource|Literal $value    The value node.
	 * @param string           $datatype The required datatype IRI.
	 *
	 * @return bool
	 */
	private function satisfies(Resource|Literal $value, string $datatype): bool {
		if ($value instanceof Resource) {
			return false;
		}

		$term = $value->toRdfPhp();
		$own  = ($term['datatype'] ?? self::XSD.'string');
		if (isset($term['lang']) === true) {
			$own = self::LANG_STRING;
		}

		if ($own !== $datatype && $this->lenient(own: $own, required: $datatype) === false) {
			return false;
		}

		return $this->wellFormed(lexical: (string)$term['value'], datatype: $own);
	}//end satisfies()

	/**
	 * Whether a number literal of one datatype satisfies another (decision 11).
	 *
	 * @param string $own      The literal's datatype.
	 * @param string $required The required datatype.
	 *
	 * @return bool
	 */
	private function lenient(string $own, string $required): bool {
		$local = str_replace(self::XSD, '', $required);

		return $local !== 'integer'
			&& in_array($local, self::LENIENT, true) === true
			&& in_array(str_replace(self::XSD, '', $own), self::LENIENT, true) === true;
	}//end lenient()

	/**
	 * Whether a lexical form is valid for an XSD datatype, calendar dates included.
	 *
	 * @param string $lexical  The lexical form.
	 * @param string $datatype The datatype IRI.
	 *
	 * @return bool
	 */
	private function wellFormed(string $lexical, string $datatype): bool {
		$local = str_replace(self::XSD, '', $datatype);
		if (isset(self::INTEGER_RANGES[$local]) === true && str_starts_with($datatype, self::XSD) === true) {
			return $this->inRange(lexical: $lexical, range: self::INTEGER_RANGES[$local]);
		}

		return $this->matchesLexical(lexical: $lexical, local: $local, datatype: $datatype);
	}//end wellFormed()

	/**
	 * Whether a lexical form matches its datatype's pattern, and names a real day for a date.
	 *
	 * A datatype without a pattern accepts every lexical form.
	 *
	 * @param string $lexical  The lexical form.
	 * @param string $local    The datatype's local name in the XSD namespace.
	 * @param string $datatype The datatype IRI.
	 *
	 * @return bool
	 */
	private function matchesLexical(string $lexical, string $local, string $datatype): bool {
		$pattern = (self::LEXICAL[$local] ?? null);
		if ($pattern === null) {
			return true;
		}

		if (preg_match($pattern, $lexical, $match) !== 1) {
			return false;
		}

		return str_starts_with($datatype, self::XSD.'date') === false
			|| checkdate((int)$match[2], (int)$match[3], (int)$match[1]);
	}//end matchesLexical()

	/**
	 * Whether an integer lexical form lies within an integer subtype's bounds.
	 *
	 * @param string                         $lexical The lexical form.
	 * @param array{0: int|null, 1: int|null} $range   The bounds.
	 *
	 * @return bool
	 */
	private function inRange(string $lexical, array $range): bool {
		if (preg_match(self::LEXICAL['integer'], $lexical) !== 1) {
			return false;
		}

		$number = (float)$lexical;

		return ($range[0] === null || $number >= $range[0]) && ($range[1] === null || $number <= $range[1]);
	}//end inRange()
}//end class
