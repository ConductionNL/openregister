<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Which reference operand a clause's arguments name, in both dialects, and the
 * value the evaluation document holds at its path.
 *
 * @spec openspec/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rules;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Rules\ConditionOperandReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ConditionOperandReader::class)]
final class ConditionOperandReaderTest extends TestCase {

	private const DOCUMENT = [
		'bedrag' => 300,
		'zaak'   => ['status' => 'open', 'leeg' => null],
		'naam'   => 'x',
	];

	/**
	 * @return array<string, array{0: array<int|string, mixed>, 1: array{operand: string, value: mixed}|null}>
	 */
	public static function cases(): array {
		return [
			'jsonlogic var first'          => [[['var' => 'bedrag'], 500], ['operand' => 'bedrag', 'value' => 300]],
			'ast prop first'               => [[['prop' => 'naam'], 'y'], ['operand' => 'naam', 'value' => 'x']],
			'literal before the reference' => [[500, ['var' => 'bedrag']], ['operand' => 'bedrag', 'value' => 300]],
			'first of two references'      => [[['var' => 'naam'], ['var' => 'bedrag']], ['operand' => 'naam', 'value' => 'x']],
			'dotted path'                  => [[['prop' => 'zaak.status'], 'dicht'], ['operand' => 'zaak.status', 'value' => 'open']],
			'path present but null'        => [[['var' => 'zaak.leeg'], 1], ['operand' => 'zaak.leeg', 'value' => null]],
			'absent path reads null'       => [[['var' => 'zaak.ontbreekt.dieper'], 1], ['operand' => 'zaak.ontbreekt.dieper', 'value' => null]],
			'step below a scalar is null'  => [[['var' => 'naam.lengte'], 1], ['operand' => 'naam.lengte', 'value' => null]],
			'var with a default list'      => [[['var' => ['bedrag', 0]], 500], ['operand' => 'bedrag', 'value' => 300]],
			'nested expression'            => [[['-' => [['prop' => 'bedrag'], 1]], 5], ['operand' => 'bedrag', 'value' => 300]],
			'two literals name nothing'    => [[1, 2], null],
			'empty path names nothing'     => [[['var' => ''], 1], null],
			'non-string path'              => [[['var' => 7], 1], null],
			'empty var list'               => [[['var' => []], 1], null],
			'two keys is no reference'     => [[['var' => 'bedrag', 'x' => 1], 1], null],
			'no arguments'                 => [[], null],
		];
	}//end cases()

	/**
	 * @param array<int|string, mixed>                  $args     The clause arguments.
	 * @param array{operand: string, value: mixed}|null $expected The reference named, with its value.
	 *
	 * @return void
	 */
	#[DataProvider('cases')]
	public function testFirstReference(array $args, ?array $expected): void {
		$reader = new ConditionOperandReader();

		$this->assertSame($expected, $reader->firstReference(args: $args, document: self::DOCUMENT));
	}//end testFirstReference()
}//end class
