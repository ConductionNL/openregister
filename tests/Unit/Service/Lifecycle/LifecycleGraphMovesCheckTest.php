<?php

/**
 * Direct tests for LifecycleGraphMovesCheck: the form, side-move and reopen declarations of a
 * lifecycle graph, each refusal with its code and message.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Service\Lifecycle\LifecycleGraphMovesCheck;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleGraphMovesCheck::class)]
class LifecycleGraphMovesCheckTest extends TestCase {

	private LifecycleGraphMovesCheck $check;

	protected function setUp(): void {
		$this->check = new LifecycleGraphMovesCheck(
			properties: ['status' => ['type' => 'string'], 'reason' => ['type' => 'string'], 'urgent' => ['type' => 'boolean']],
			field: 'status'
		);
	}//end setUp()

	public function testAValidFormHasNoErrors(): void {
		$this->assertSame([], $this->check->formErrors(form: ['properties' => ['reason', 'urgent'], 'required' => ['reason']], where: 'graph.form'));
	}//end testAValidFormHasNoErrors()

	public function testAFormWithoutPropertiesIsRefused(): void {
		foreach (['not a form', [], ['properties' => []], ['properties' => 'reason']] as $form) {
			$errors = $this->check->formErrors(form: $form, where: 'graph.form');
			$this->assertSame([['code' => 'lifecycle-graph-form-invalid', 'message' => 'x-openregister-lifecycle.graph.form must declare a non-empty `properties` list.']], $errors);
		}
	}//end testAFormWithoutPropertiesIsRefused()

	public function testFormPropertiesMustBeDeclaredAndNotTheLifecycleField(): void {
		$errors = $this->check->formErrors(form: ['properties' => ['unknown', 7, 'status', 'reason']], where: 'graph.form');

		$this->assertSame(
			[
				'x-openregister-lifecycle.graph.form property "unknown" is not declared in `properties`.',
				'x-openregister-lifecycle.graph.form property "integer" is not declared in `properties`.',
				'x-openregister-lifecycle.graph.form may not name the lifecycle field "status".',
			],
			array_column($errors, 'message')
		);
	}//end testFormPropertiesMustBeDeclaredAndNotTheLifecycleField()

	public function testFormRequiredMustBeAListOfItsProperties(): void {
		$this->assertSame(
			['x-openregister-lifecycle.graph.form.required must be a list.'],
			array_column($this->check->formErrors(form: ['properties' => ['reason'], 'required' => 'reason'], where: 'graph.form'), 'message')
		);
		$this->assertSame(
			[
				'x-openregister-lifecycle.graph.form.required "urgent" is not one of its `properties`.',
				'x-openregister-lifecycle.graph.form.required "NULL" is not one of its `properties`.',
			],
			array_column($this->check->formErrors(form: ['properties' => ['reason'], 'required' => ['reason', 'urgent', null]], where: 'graph.form'), 'message')
		);
	}//end testFormRequiredMustBeAListOfItsProperties()

	public function testFormOnAcceptsAnyFinalOrNothing(): void {
		$this->assertSame([], $this->check->formOnErrors(form: 'no form'));
		$this->assertSame([], $this->check->formOnErrors(form: ['properties' => ['reason']]));
		$this->assertSame([], $this->check->formOnErrors(form: ['on' => 'any']));
		$this->assertSame([], $this->check->formOnErrors(form: ['on' => 'final']));
		$this->assertSame(
			[['code' => 'lifecycle-graph-form-invalid', 'message' => 'x-openregister-lifecycle.graph.form.on must be one of any|final.']],
			$this->check->formOnErrors(form: ['on' => 'first'])
		);
	}//end testFormOnAcceptsAnyFinalOrNothing()

	public function testSideMovesMustBeANamedMap(): void {
		foreach (['x', [], [['field' => 'urgent', 'set' => true]]] as $sideMoves) {
			$this->assertSame(
				[['code' => 'lifecycle-graph-sidemove-invalid', 'message' => 'x-openregister-lifecycle.graph.sideMoves must be a map of named side moves.']],
				$this->check->sideMoveErrors(sideMoves: $sideMoves)
			);
		}
	}//end testSideMovesMustBeANamedMap()

	public function testValidSideMovesHaveNoErrors(): void {
		$this->assertSame(
			[],
			$this->check->sideMoveErrors(sideMoves: [
				'flag' => ['field' => 'urgent', 'set' => true, 'label' => 'Mark urgent'],
				'note' => ['form' => ['properties' => ['reason']]],
			])
		);
	}//end testValidSideMovesHaveNoErrors()

	public function testSideMoveRefusals(): void {
		$errors = $this->check->sideMoveErrors(sideMoves: [
			'reopen' => ['field' => 'urgent', 'set' => true],
			'move-to-done' => ['field' => 'urgent', 'set' => true],
			'scalar' => 'urgent',
			'empty' => ['label' => 'Nothing'],
			'lifecycle' => ['field' => 'status', 'set' => 'yes', 'label' => ''],
			'badform' => ['form' => ['properties' => ['missing']]],
		]);

		$this->assertSame(
			[
				'x-openregister-lifecycle.graph.sideMoves "reopen" takes an action name the graph already uses.',
				'x-openregister-lifecycle.graph.sideMoves "move-to-done" takes an action name the graph already uses.',
				'x-openregister-lifecycle.graph.sideMoves "scalar" must be an object.',
				'x-openregister-lifecycle.graph.sideMoves.empty must declare a `field` or a `form`.',
				'x-openregister-lifecycle.graph.sideMoves.lifecycle.field must name a declared property other than the lifecycle field.',
				'x-openregister-lifecycle.graph.sideMoves.lifecycle.set must be true or false.',
				'x-openregister-lifecycle.graph.sideMoves.lifecycle.label must be a non-empty string.',
				'x-openregister-lifecycle.graph.sideMoves.badform.form property "missing" is not declared in `properties`.',
			],
			array_column($errors, 'message')
		);
		$this->assertSame(['lifecycle-graph-sidemove-invalid'], array_values(array_unique(array_slice(array_column($errors, 'code'), 0, 7))));
		$this->assertSame('lifecycle-graph-form-invalid', $errors[7]['code']);
	}//end testSideMoveRefusals()

	public function testValidReopensHaveNoErrors(): void {
		$this->assertSame([], $this->check->reopenErrors(reopen: []));
		$this->assertSame([], $this->check->reopenErrors(reopen: ['to' => 'b6c1d2e3-0000-4000-8000-000000000001', 'requires' => 'reopen-case']));
		$this->assertSame([], $this->check->reopenErrors(reopen: ['to' => ['status' => 'open'], 'form' => ['properties' => ['reason']]]));
	}//end testValidReopensHaveNoErrors()

	public function testReopenRefusals(): void {
		$this->assertSame(
			[['code' => 'lifecycle-graph-reopen-invalid', 'message' => 'x-openregister-lifecycle.graph.reopen must be an object.']],
			$this->check->reopenErrors(reopen: 'first')
		);

		foreach (['', [], ['open'], 7] as $target) {
			$this->assertSame(
				['x-openregister-lifecycle.graph.reopen.to must be "first", a sibling uuid or a {property: value} filter.'],
				array_column($this->check->reopenErrors(reopen: ['to' => $target]), 'message')
			);
		}

		foreach (['  ', 7] as $requires) {
			$this->assertSame(
				['x-openregister-lifecycle.graph.reopen.requires must name an action.'],
				array_column($this->check->reopenErrors(reopen: ['requires' => $requires]), 'message')
			);
		}

		$this->assertSame(
			['x-openregister-lifecycle.graph.reopen.form may not name the lifecycle field "status".'],
			array_column($this->check->reopenErrors(reopen: ['form' => ['properties' => ['status']]]), 'message')
		);
	}//end testReopenRefusals()
}//end class
