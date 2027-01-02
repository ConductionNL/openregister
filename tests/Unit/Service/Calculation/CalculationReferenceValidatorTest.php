<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Calculation\CalculationReferenceValidator;
use OCA\OpenRegister\Service\Calculation\CalculationWalk;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The reference and aggregate-reference blocks of a calculation annotation are checked for shape.
 *
 * @spec openspec/specs/computed-fields/spec.md
 */
#[CoversClass(CalculationReferenceValidator::class)]
#[UsesClass(CalculationWalk::class)]
final class CalculationReferenceValidatorTest extends TestCase {

	/**
	 * The error codes a schema's reference blocks produce.
	 *
	 * @param array<string, mixed> $schema The schema.
	 *
	 * @return list<string> The codes, in order.
	 */
	private static function codes(array $schema): array {
		$walk = new CalculationWalk(propKeys: ['owner', 'amount'], referenceKeys: [], aggregateRefKeys: []);
		(new CalculationReferenceValidator())->validate($schema, $walk);

		return array_column($walk->errors, 'code');
	}//end codes()

	public static function schemas(): array {
		return [
			'no blocks'                    => [[], []],
			'blocks that are not maps'     => [['x-openregister-references' => 'x', 'x-openregister-aggregate-refs' => 3], []],
			'valid relatedObject'          => [['x-openregister-references' => ['o' => ['schema' => 'person', 'mode' => 'relatedObject', 'field' => 'owner']]], []],
			'valid lookup'                 => [['x-openregister-references' => ['o' => ['schema' => 'person', 'mode' => 'lookup', 'filters' => []]]], []],
			'unnamed reference'            => [['x-openregister-references' => [0 => ['schema' => 'person']]], ['reference-malformed']],
			'reference not an object'      => [['x-openregister-references' => ['o' => 'person']], ['reference-malformed']],
			'no schema and a bad mode'     => [['x-openregister-references' => ['o' => ['mode' => 'join']]], ['reference-no-schema', 'reference-bad-mode']],
			'relatedObject without field'  => [['x-openregister-references' => ['o' => ['schema' => 'p', 'mode' => 'relatedObject']]], ['reference-no-field']],
			'relatedObject unknown field'  => [['x-openregister-references' => ['o' => ['schema' => 'p', 'mode' => 'relatedObject', 'field' => 'x']]], ['reference-field-unknown']],
			'lookup without filters'       => [['x-openregister-references' => ['o' => ['schema' => 'p', 'mode' => 'lookup']]], ['reference-no-filters']],
			'valid count'                  => [['x-openregister-aggregate-refs' => ['n' => ['schema' => 'task', 'metric' => 'count']]], []],
			'valid sum'                    => [['x-openregister-aggregate-refs' => ['n' => ['schema' => 'task', 'metric' => 'sum', 'field' => 'hours']]], []],
			'unnamed aggregate'            => [['x-openregister-aggregate-refs' => ['' => ['schema' => 'task']]], ['aggregate-ref-malformed']],
			'aggregate without schema'     => [['x-openregister-aggregate-refs' => ['n' => ['metric' => 'count']]], ['aggregate-ref-no-schema']],
			'aggregate bad metric'         => [['x-openregister-aggregate-refs' => ['n' => ['schema' => 't', 'metric' => 'median', 'field' => 'h']]], ['aggregate-ref-bad-metric']],
			'sum without field'            => [['x-openregister-aggregate-refs' => ['n' => ['schema' => 't', 'metric' => 'sum']]], ['aggregate-ref-no-field']],
			'both blocks, references first' => [
				[
					'x-openregister-aggregate-refs' => ['n' => ['schema' => 't', 'metric' => 'avg']],
					'x-openregister-references'     => ['o' => ['schema' => 'p', 'mode' => 'lookup']],
				],
				['reference-no-filters', 'aggregate-ref-no-field'],
			],
		];
	}//end schemas()

	#[DataProvider('schemas')]
	public function testTheBlocksGiveTheirErrorCodes(array $schema, array $expected): void {
		$this->assertSame($expected, self::codes($schema));
	}//end testTheBlocksGiveTheirErrorCodes()

	public function testAMessageNamesTheReference(): void {
		$walk = new CalculationWalk(propKeys: ['owner'], referenceKeys: [], aggregateRefKeys: []);
		(new CalculationReferenceValidator())->validate(['x-openregister-references' => ['manager' => ['schema' => 'p', 'mode' => 'relatedObject', 'field' => 'boss']]], $walk);

		$this->assertSame('Reference "manager": field "boss" is not a schema property.', $walk->errors[0]['message']);
	}//end testAMessageNamesTheReference()
}//end class
