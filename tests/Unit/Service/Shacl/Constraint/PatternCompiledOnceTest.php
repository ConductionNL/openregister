<?php

/**
 * sh:pattern is translated once, when the shapes are compiled.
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

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Shacl\Constraint;

use EasyRdf\Graph;
use EasyRdf\Literal;
use OCA\OpenRegister\Service\Shacl\Constraint\ConstraintInput;
use OCA\OpenRegister\Service\Shacl\Constraint\PatternConstraint;
use OCA\OpenRegister\Service\Shacl\Constraint\ValueNodes;
use OCA\OpenRegister\Service\Shacl\ShaclResult;
use OCA\OpenRegister\Service\Shacl\ShapeCompiler;
use OCA\OpenRegister\Service\Shacl\ShapeEvaluator;
use OCA\OpenRegister\Service\Shacl\UnsupportedPatternException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Scenario "A pattern is compiled once, when the shapes are compiled" of #20888.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.4
 */
#[CoversClass(ShapeCompiler::class)]
#[CoversClass(PatternConstraint::class)]
#[UsesClass(ShapeEvaluator::class)]
#[UsesClass(ConstraintInput::class)]
#[UsesClass(ValueNodes::class)]
final class PatternCompiledOnceTest extends TestCase {

	private const PREFIXES = "@prefix sh: <http://www.w3.org/ns/shacl#> .\n@prefix ex: <http://example.org/> .\n";

	private const PATTERN = 'http://www.w3.org/ns/shacl#PatternConstraintComponent';

	/**
	 * Compile one property shape on ex:p with the given constraint.
	 *
	 * @param string $constraint The Turtle of the constraint.
	 *
	 * @return array{shapes: array<string, array<string, mixed>>}
	 */
	private function compile(string $constraint): array {
		$shapes = new Graph();
		$shapes->parse(self::PREFIXES.'ex:s sh:targetNode ex:a , ex:b ; sh:path ex:p ; '.$constraint.' .', 'turtle');

		return (new ShapeCompiler())->compile($shapes);
	}//end compile()

	public function testTheCompiledTreeCarriesThePcre(): void {
		$compiled = $this->compile('sh:pattern "^ab+$" ; sh:flags "i"');

		$constraints = $compiled['shapes']['http://example.org/s']['constraints'];
		$pattern     = array_values(array_filter($constraints, static fn (array $pair): bool => $pair[0] === self::PATTERN));

		$this->assertCount(1, $pattern);
		$this->assertSame('literal', $pattern[0][1][PatternConstraint::COMPILED][0]['type']);
		$this->assertMatchesRegularExpression($pattern[0][1][PatternConstraint::COMPILED][0]['value'], 'ABBB');
		$this->assertDoesNotMatchRegularExpression($pattern[0][1][PatternConstraint::COMPILED][0]['value'], 'abc');
	}//end testTheCompiledTreeCarriesThePcre()

	public function testEveryFocusNodeIsCheckedWithTheCompiledPcre(): void {
		$compiled = $this->compile('sh:pattern "^ab+$"');
		$data     = new Graph();
		$data->parse(self::PREFIXES.'ex:a ex:p "abb" , "ba" . ex:b ex:p "x" , "ab" .', 'turtle');

		$results = (new ShapeEvaluator())->validate($compiled, $data)->results();

		$this->assertSame(['ba', 'x'], array_map(static fn (ShaclResult $result): string => $result->value['value'], $results));
	}//end testEveryFocusNodeIsCheckedWithTheCompiledPcre()

	public function testTheConstraintUsesTheCompiledPcreOverThePattern(): void {
		// The compiled PCRE wins: a stale sh:pattern next to it is not translated again.
		$values = [new Literal('abc'), new Literal('xyz')];
		$params = [
			'http://www.w3.org/ns/shacl#pattern' => [['type' => 'literal', 'value' => '^abc$']],
			PatternConstraint::COMPILED          => [['type' => 'literal', 'value' => '/^x/u']],
		];

		$results = (new PatternConstraint())->validate(new ConstraintInput(new Graph(), new ValueNodes(new Literal('f'), $values)), $params);

		$this->assertSame(['abc'], array_map(static fn (Literal $value): string => (string)$value->getValue(), $results));
	}//end testTheConstraintUsesTheCompiledPcreOverThePattern()

	public function testAnUntranslatablePatternIsRefusedWhenItIsCompiled(): void {
		$this->expectException(UnsupportedPatternException::class);
		$this->expectExceptionMessage('character class subtraction');

		$this->compile('sh:pattern "[a-z-[aeiou]]"');
	}//end testAnUntranslatablePatternIsRefusedWhenItIsCompiled()

	public function testUncompiledParametersStillFailClosed(): void {
		// A caller that hands the component raw parameters gets every value node back for a pattern it cannot translate.
		$values = [new Literal('a')];
		$params = ['http://www.w3.org/ns/shacl#pattern' => [['type' => 'literal', 'value' => '[a-z-[aeiou]]']]];

		$results = (new PatternConstraint())->validate(new ConstraintInput(new Graph(), new ValueNodes(new Literal('f'), $values)), $params);

		$this->assertSame($values, $results);
	}//end testUncompiledParametersStillFailClosed()
}//end class
