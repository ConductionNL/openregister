<?php

/**
 * The node kind, value range and string-based constraint components, through the evaluator.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Shacl\Constraint
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Shacl\Constraint;

use EasyRdf\Graph;
use OCA\OpenRegister\Service\Shacl\Constraint\LanguageInConstraint;
use OCA\OpenRegister\Service\Shacl\Constraint\MaxLengthConstraint;
use OCA\OpenRegister\Service\Shacl\Constraint\MinLengthConstraint;
use OCA\OpenRegister\Service\Shacl\Constraint\NodeKindConstraint;
use OCA\OpenRegister\Service\Shacl\Constraint\PatternConstraint;
use OCA\OpenRegister\Service\Shacl\Constraint\TermText;
use OCA\OpenRegister\Service\Shacl\Constraint\UniqueLangConstraint;
use OCA\OpenRegister\Service\Shacl\Constraint\ValueRangeConstraint;
use OCA\OpenRegister\Service\Shacl\ShaclResult;
use OCA\OpenRegister\Service\Shacl\ShapeCompiler;
use OCA\OpenRegister\Service\Shacl\ShapeEvaluator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Each component reports exactly the value nodes the recommendation names.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.4
 */
#[CoversClass(LanguageInConstraint::class)]
#[CoversClass(MinLengthConstraint::class)]
#[CoversClass(MaxLengthConstraint::class)]
#[CoversClass(NodeKindConstraint::class)]
#[CoversClass(PatternConstraint::class)]
#[CoversClass(UniqueLangConstraint::class)]
#[CoversClass(ValueRangeConstraint::class)]
#[CoversClass(TermText::class)]
#[UsesClass(ShapeCompiler::class)]
#[UsesClass(ShapeEvaluator::class)]
final class StringConstraintsTest extends TestCase {

	private const PREFIXES = "@prefix sh: <http://www.w3.org/ns/shacl#> .\n@prefix ex: <http://example.org/> .\n";

	/**
	 * The values of ex:p on ex:a, one constraint, and the offending values.
	 *
	 * @return array<string, array{0: string, 1: string, 2: array<int, string|null>}>
	 */
	public static function cases(): array {
		return [
			'minLength'                 => ['"ab" , "abc" , ex:i', 'sh:minLength 3', ['ab']],
			'maxLength counts an IRI'   => ['"ab" , ex:longer', 'sh:maxLength 3', ['http://example.org/longer']],
			'length refuses a bnode'    => ['[ ex:q 1 ]', 'sh:maxLength 30', ['bnode']],
			'a Dutch postcode pattern'  => ['"1234 AB" , "1234A"', 'sh:pattern "^[1-9][0-9]{3} ?[A-Z]{2}$"', ['1234A']],
			'a pattern with a flag'     => ['"abc" , "ABC" , "xyz"', 'sh:pattern "^abc$" ; sh:flags "i"', ['xyz']],
			'an untranslatable pattern' => ['"a"', 'sh:pattern "[a-z-[aeiou]]"', ['a']],
			'nodeKind IRI'              => ['ex:i , "lit" , [ ex:q 1 ]', 'sh:nodeKind sh:IRI', ['lit', 'bnode']],
			'nodeKind IRIOrLiteral'     => ['ex:i , "lit" , [ ex:q 1 ]', 'sh:nodeKind sh:IRIOrLiteral', ['bnode']],
			'nodeKind BlankNode'        => ['ex:i , [ ex:q 1 ]', 'sh:nodeKind sh:BlankNode', ['http://example.org/i']],
			'uniqueLang'                => ['"a"@nl , "b"@NL , "c"@en , "d"', 'sh:uniqueLang true', [null]],
			'minInclusive on numbers'   => ['1 , 2 , 2.5 , "x"', 'sh:minInclusive 2', ['1', 'x']],
			'minExclusive on numbers'   => ['2 , 3', 'sh:minExclusive 2', ['2']],
			'maxExclusive on dates'     => ['"2026-01-01"^^<http://www.w3.org/2001/XMLSchema#date> , "2027-01-01"^^<http://www.w3.org/2001/XMLSchema#date> , 5', 'sh:maxExclusive "2026-12-31"^^<http://www.w3.org/2001/XMLSchema#date>', ['2027-01-01', '5']],
			'dateTimes on the timeline'  => ['"2026-01-01T12:00:00+02:00"^^<http://www.w3.org/2001/XMLSchema#dateTime> , "2026-01-01T09:00:00Z"^^<http://www.w3.org/2001/XMLSchema#dateTime> , "2026-01-01T12:00:00"^^<http://www.w3.org/2001/XMLSchema#dateTime>', 'sh:minInclusive "2026-01-01T10:00:00Z"^^<http://www.w3.org/2001/XMLSchema#dateTime>', ['2026-01-01T09:00:00Z', '2026-01-01T12:00:00']],
			'maxInclusive refuses IRIs' => ['ex:i , 10', 'sh:maxInclusive 10', ['http://example.org/i']],
			'numbers compare as numbers' => ['9 , 10', 'sh:maxInclusive 9', ['10']],
			'strings compare as text'   => ['"b" , "d"', 'sh:maxInclusive "c"', ['d']],
			'languageIn from a list'    => ['"a"@nl , "b"@nl-BE , "c"@en , "d" , "e"@NL', 'sh:languageIn ( "nl" "fr" )', ['c', 'd']],
			'languageIn with a wildcard' => ['"a"@de , "b"', 'sh:languageIn ( "*" )', ['b']],
			'uniqueLang false'          => ['"a"@nl , "b"@nl', 'sh:uniqueLang false', []],
		];
	}//end cases()

	/**
	 * A property shape on ex:p reports exactly the offending value nodes.
	 *
	 * @param string                  $values     The Turtle objects of ex:a ex:p.
	 * @param string                  $constraint The Turtle of the constraint.
	 * @param array<int, string|null> $expected   The offending values: text, "bnode", or null for no value.
	 *
	 * @return void
	 */
	#[DataProvider('cases')]
	public function testTheComponentReportsItsValueNodes(string $values, string $constraint, array $expected): void {
		$shapes = new Graph();
		$shapes->parse(self::PREFIXES.'ex:s sh:targetNode ex:a ; sh:path ex:p ; '.$constraint.' .', 'turtle');
		$data = new Graph();
		$data->parse(self::PREFIXES.'ex:a ex:p '.$values.' .', 'turtle');

		$report = (new ShapeEvaluator())->validate((new ShapeCompiler())->compile($shapes), $data);

		$this->assertSame(
			$expected,
			array_map(
				static fn (ShaclResult $result): ?string => match ($result->value['type'] ?? null) {
					null    => null,
					'bnode' => 'bnode',
					default => $result->value['value'],
				},
				$report->results()
			)
		);
	}//end testTheComponentReportsItsValueNodes()
}//end class
