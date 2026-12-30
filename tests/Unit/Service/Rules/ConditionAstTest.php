<?php

/**
 * Direct test of the JSON-AST shape check and that ConditionDialect answers the same.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rules
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rules;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Rules\ConditionAst;
use OCA\OpenRegister\Service\Rules\ConditionDialect;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins ConditionAst::isWellFormed and that ConditionDialect::isWellFormedAst delegates.
 */
#[CoversClass(\OCA\OpenRegister\Service\Rules\ConditionAst::class)]
#[CoversClass(\OCA\OpenRegister\Service\Rules\ConditionDialect::class)]
final class ConditionAstTest extends TestCase {

	/**
	 * Nodes and whether the evaluator could run them.
	 *
	 * @return array<string, array{0: mixed, 1: bool}>
	 */
	public static function nodes(): array {
		return [
			'a bare scalar is a literal operand' => ['bezwaar', true],
			'one known operator' => [['gt' => [['prop' => 'leeftijd'], 18]], true],
			'a list of nodes' => [[['prop' => 'a'], 3], true],
			'an unknown operator' => [['nope' => [1, 2]], false],
			'an unknown operator below a known one' => [['eq' => [['nope' => 1], 2]], false],
			'a node with two keys' => [['gt' => [1, 2], 'eq' => [1, 1]], false],
			'lit is not descended into' => [['lit' => ['nope' => 1, 'other' => 2]], true],
			'a dict operator walks its named values' => [['dateAdd' => ['date' => ['prop' => 'start'], 'amount' => 3, 'unit' => 'days']], true],
			'a dict operator refuses an unknown operator in a value' => [['dateAdd' => ['date' => ['nope' => 1], 'amount' => 3]], false],
			'a dict operator needs an object' => [['dateDiff' => 'P1D'], false],
		];
	}//end nodes()

	/**
	 * Each node is judged as the evaluator would run it.
	 *
	 * @param mixed $node     The node.
	 * @param bool  $expected Whether it is well formed.
	 *
	 * @return void
	 */
	#[DataProvider('nodes')]
	public function testJudgesTheNode(mixed $node, bool $expected): void {
		$this->assertSame($expected, ConditionAst::isWellFormed(node: $node));
	}//end testJudgesTheNode()

	/**
	 * ConditionDialect::isWellFormedAst delegates, so old callers get the same answer.
	 *
	 * @param mixed $node     The node.
	 * @param bool  $expected Whether it is well formed.
	 *
	 * @return void
	 */
	#[DataProvider('nodes')]
	public function testConditionDialectAnswersTheSame(mixed $node, bool $expected): void {
		$this->assertSame($expected, ConditionDialect::isWellFormedAst(node: $node));
	}//end testConditionDialectAnswersTheSame()
}//end class
