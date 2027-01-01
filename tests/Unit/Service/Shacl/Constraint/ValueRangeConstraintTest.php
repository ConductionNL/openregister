<?php

/**
 * ValueRangeConstraint: decimals compare exactly, doubles as floats.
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
use OCA\OpenRegister\Service\Shacl\Constraint\ValueRangeConstraint;
use OCA\OpenRegister\Service\Shacl\ShaclResult;
use OCA\OpenRegister\Service\Shacl\ShapeCompiler;
use OCA\OpenRegister\Service\Shacl\ShapeEvaluator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Scenario "Decimals beyond double precision compare exactly" of #20888.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.4
 */
#[CoversClass(ValueRangeConstraint::class)]
#[UsesClass(ShapeCompiler::class)]
#[UsesClass(ShapeEvaluator::class)]
final class ValueRangeConstraintTest extends TestCase {

	private const PREFIXES = "@prefix sh: <http://www.w3.org/ns/shacl#> .\n@prefix ex: <http://example.org/> .\n"
		."@prefix xsd: <http://www.w3.org/2001/XMLSchema#> .\n";

	/**
	 * The range parameter and its bound, the values of ex:p, and the values that are results.
	 *
	 * @return array<string, array{0: string, 1: string, 2: array<int, string>}>
	 */
	public static function cases(): array {
		return [
			'beyond double precision'     => [
				'sh:maxInclusive "0.30000000000000001"^^xsd:decimal',
				'"0.30000000000000001"^^xsd:decimal , "0.30000000000000002"^^xsd:decimal',
				['0.30000000000000002'],
			],
			'a long integer'              => [
				'sh:maxExclusive "9007199254740993"^^xsd:decimal',
				'"9007199254740992"^^xsd:decimal , "9007199254740993"^^xsd:decimal',
				['9007199254740993.0'],
			],
			'padding zeros and signs'     => [
				'sh:minInclusive "-0.50"^^xsd:decimal',
				'"-0.5"^^xsd:decimal , "+000.25"^^xsd:decimal , "-1"^^xsd:decimal , "0"^^xsd:decimal , "-.6"^^xsd:decimal',
				['-1.0', '-0.6'],
			],
			'negative magnitudes reverse' => [
				'sh:maxInclusive "-10.5"^^xsd:decimal',
				'"-10.50"^^xsd:decimal , "-9.99"^^xsd:decimal , "-100"^^xsd:decimal',
				['-9.99'],
			],
			'zero equals negative zero'   => ['sh:minExclusive "0"^^xsd:decimal', '"-0.0"^^xsd:decimal , "0.0001"^^xsd:decimal', ['-0.0']],
			'an exponent still compares'  => ['sh:maxInclusive "1e3"^^xsd:double', '"999.5"^^xsd:double , "1.5E3"^^xsd:double', ['1.5E3']],
		];
	}//end cases()

	/**
	 * A property shape with a range reports exactly the values outside it.
	 *
	 * @param string             $range    The range parameter and bound, in Turtle.
	 * @param string             $values   The Turtle objects of ex:a ex:p.
	 * @param array<int, string> $expected The offending lexical forms.
	 *
	 * @return void
	 */
	#[DataProvider('cases')]
	public function testTheRangeReportsItsValueNodes(string $range, string $values, array $expected): void {
		$shapes = new Graph();
		$shapes->parse(self::PREFIXES.'ex:s sh:targetNode ex:a ; sh:path ex:p ; '.$range.' .', 'turtle');
		$data = new Graph();
		$data->parse(self::PREFIXES.'ex:a ex:p '.$values.' .', 'turtle');

		$results = (new ShapeEvaluator())->validate((new ShapeCompiler())->compile($shapes), $data)->results();

		$this->assertSame($expected, array_map(static fn (ShaclResult $result): string => $result->value['value'], $results));
	}//end testTheRangeReportsItsValueNodes()
}//end class
