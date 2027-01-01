<?php

/**
 * DatatypeConstraint: the datatype and a valid lexical form, numbers lenient.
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
use OCA\OpenRegister\Service\Shacl\Constraint\DatatypeConstraint;
use OCA\OpenRegister\Service\Shacl\ShaclResult;
use OCA\OpenRegister\Service\Shacl\ShapeCompiler;
use OCA\OpenRegister\Service\Shacl\ShapeEvaluator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Scenario "An ill-formed date fails sh:datatype" of #17103, and decision 11.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.4
 */
#[CoversClass(DatatypeConstraint::class)]
#[UsesClass(ShapeCompiler::class)]
#[UsesClass(ShapeEvaluator::class)]
final class DatatypeConstraintTest extends TestCase {

	private const PREFIXES = "@prefix sh: <http://www.w3.org/ns/shacl#> .\n@prefix ex: <http://example.org/> .\n"
		."@prefix xsd: <http://www.w3.org/2001/XMLSchema#> .\n";

	/**
	 * Values of ex:p, the required datatype, and the values that are results.
	 *
	 * @return array<string, array{0: string, 1: string, 2: array<int, string>}>
	 */
	public static function cases(): array {
		return [
			'an ill-formed date'              => ['"2026-13-40"^^xsd:date , "2026-12-27"^^xsd:date', 'xsd:date', ['2026-13-40']],
			'the 30th of February'            => ['"2026-02-30"^^xsd:date', 'xsd:date', ['2026-02-30']],
			'a plain string is not a date'    => ['"2026-12-27"', 'xsd:date', ['2026-12-27']],
			'a dateTime'                      => ['"2026-12-27T20:45:00Z"^^xsd:dateTime , "2026-12-27T25:00:00"^^xsd:dateTime', 'xsd:dateTime', ['2026-12-27T25:00:00']],
			'a language string'               => ['"huis"@nl , "huis"', 'rdf:langString', ['huis']],
			'an IRI is never a literal'       => ['ex:i , "x"', 'xsd:string', ['http://example.org/i']],
			'a JSON integer is a decimal'     => ['5 , 2.5 , 1e3 , "x"', 'xsd:decimal', ['x']],
			'a decimal is not an integer'     => ['5 , 2.5', 'xsd:integer', ['2.5']],
			'an ill-formed integer'           => ['"5a"^^xsd:integer', 'xsd:integer', ['5a']],
			'a byte out of range'             => ['"300"^^xsd:byte , "-5"^^xsd:byte , "c"^^xsd:byte', 'xsd:byte', ['300', 'c']],
			'a boolean'                       => ['true , "yes"^^xsd:boolean', 'xsd:boolean', ['yes']],
			'24:00:00 ends the day'           => [
				'"24:00:00"^^xsd:time , "24:00:00.000Z"^^xsd:time , "24:00:01"^^xsd:time , "24:30:00"^^xsd:time',
				'xsd:time',
				['24:00:01', '24:30:00'],
			],
			'a dateTime at 24:00:00'          => [
				'"2026-12-28T24:00:00"^^xsd:dateTime , "2026-12-28T24:00:00.5"^^xsd:dateTime',
				'xsd:dateTime',
				['2026-12-28T24:00:00.5'],
			],
		];
	}//end cases()

	/**
	 * A property shape with sh:datatype reports exactly the offending values.
	 *
	 * @param string             $values   The Turtle objects of ex:a ex:p.
	 * @param string             $datatype The required datatype.
	 * @param array<int, string> $expected The offending lexical forms or IRIs.
	 *
	 * @return void
	 */
	#[DataProvider('cases')]
	public function testTheDatatypeReportsItsValueNodes(string $values, string $datatype, array $expected): void {
		$prefixes = self::PREFIXES."@prefix rdf: <http://www.w3.org/1999/02/22-rdf-syntax-ns#> .\n";
		$shapes   = new Graph();
		$shapes->parse($prefixes.'ex:s sh:targetNode ex:a ; sh:path ex:p ; sh:datatype '.$datatype.' .', 'turtle');
		$data = new Graph();
		$data->parse($prefixes.'ex:a ex:p '.$values.' .', 'turtle');

		$results = (new ShapeEvaluator())->validate((new ShapeCompiler())->compile($shapes), $data)->results();

		$this->assertSame($expected, array_map(static fn (ShaclResult $result): string => $result->value['value'], $results));
		$this->assertSame(array_fill(0, count($expected), 'http://www.w3.org/ns/shacl#DatatypeConstraintComponent'), array_column(array_map(static fn (ShaclResult $r): array => [$r->component], $results), 0));
	}//end testTheDatatypeReportsItsValueNodes()
}//end class
