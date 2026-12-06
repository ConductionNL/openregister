<?php

/**
 * Direct tests for CasePlanValidation::validateNode and LifecycleTransitionResolver::movesOffTheEdges,
 * two public methods no unit test called by name.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Case
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Case;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Exception\CaseValidationException;
use OCA\OpenRegister\Service\Case\CasePlanValidation;
use OCA\OpenRegister\Service\Case\CaseSentryEvaluator;
use OCA\OpenRegister\Service\Lifecycle\LifecycleActionContext;
use OCA\OpenRegister\Service\Lifecycle\LifecycleOffEdgeMarks;
use OCA\OpenRegister\Service\Lifecycle\LifecycleTransitionResolver;
use PHPUnit\Framework\TestCase;

final class CasePlanNodeAndOffEdgeDirectTest extends TestCase {

	public function testANodeIsNormalisedWithItsTrimmedKeyAndCheckedChildren(): void {
		$sentries = $this->createMock(CaseSentryEvaluator::class);
		$sentries->expects($this->exactly(4))->method('validateCriteria');

		$node = (new CasePlanValidation($sentries))->validateNode(
			['key' => ' intake ', 'type' => 'stage', 'children' => [['key' => 'check', 'type' => 'humanTask']]],
			'items[0]'
		);

		$this->assertSame('intake', $node['key']);
		$this->assertSame('check', $node['children'][0]['key']);
		$this->assertSame([], $node['children'][0]['children']);
	}

	public function testTheNodesGuardsGoToTheSentryCheckUnderItsKey(): void {
		$entry    = [['on' => 'complete', 'item' => 'intake']];
		$sentries = $this->createMock(CaseSentryEvaluator::class);
		$seen     = [];
		$sentries->method('validateCriteria')->willReturnCallback(
			function (mixed $criteria, string $where) use (&$seen): void {
				$seen[] = [$criteria, $where];
			}
		);

		(new CasePlanValidation($sentries))->validateNode(['key' => 'besluit', 'type' => 'humanTask', 'entryCriteria' => $entry], 'items[1]');

		$this->assertSame([[$entry, "'besluit' entry"], [null, "'besluit' exit"]], $seen);
	}

	public function testAKeyAlreadyValidatedIsRefusedWithThePathItCameFrom(): void {
		$validation = new CasePlanValidation($this->createMock(CaseSentryEvaluator::class));
		$validation->validateNode(['key' => 'a', 'type' => 'humanTask'], 'items[0]');

		$this->expectException(CaseValidationException::class);
		$this->expectExceptionMessage("items[3] repeats item key 'a'");
		$validation->validateNode(['key' => 'a', 'type' => 'milestone'], 'items[3]');
	}

	public function testARefusedChildNamesItsPathUnderTheNode(): void {
		$this->expectException(CaseValidationException::class);
		$this->expectExceptionMessage('items[2].children[1] needs a `key`');

		(new CasePlanValidation($this->createMock(CaseSentryEvaluator::class)))->validateNode(
			['key' => 's', 'type' => 'stage', 'children' => [['key' => 'c', 'type' => 'humanTask'], ['type' => 'humanTask']]],
			'items[2]'
		);
	}

	public function testABadRepetitionIsRefused(): void {
		$this->expectException(CaseValidationException::class);
		$this->expectExceptionMessage("'r'.repetition must be");

		(new CasePlanValidation($this->createMock(CaseSentryEvaluator::class)))
			->validateNode(['key' => 'r', 'type' => 'humanTask', 'repetition' => ['max' => 0]], 'items[0]');
	}

	public function testAnObjectMovesOffTheEdgesWhileAnAppHoldsItsMark(): void {
		$marks    = new LifecycleOffEdgeMarks();
		$resolver = new LifecycleTransitionResolver($this->createMock(LifecycleActionContext::class), $marks);

		$this->assertFalse($resolver->movesOffTheEdges('u-1'));

		$marks->enter('u-1', 'dossiq', 'import');
		$this->assertTrue($resolver->movesOffTheEdges('u-1'));
		$this->assertFalse($resolver->movesOffTheEdges('u-2'));

		$marks->leave('u-1');
		$this->assertFalse($resolver->movesOffTheEdges('u-1'));
	}
}
