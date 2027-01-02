<?php

/**
 * OpenRegister GraphMoveForms
 *
 * Publishes a graph move's form as the action's inputs and checks the values
 * a caller posts with the move.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Exception\InvalidTransitionInputException;
use OCA\OpenRegister\Service\Lifecycle\GraphMoveForms;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Lifecycle\GraphMoveForms::class)]
#[UsesClass(\OCA\OpenRegister\Exception\InvalidTransitionInputException::class)]
class GraphMoveFormsTest extends TestCase {

	/**
	 * The forms under test.
	 *
	 * @var GraphMoveForms
	 */
	private GraphMoveForms $forms;

	/**
	 * Build the forms.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->forms = new GraphMoveForms();
	}//end setUp()

	/**
	 * A published action carries its form's inputs; without a form it is unchanged.
	 *
	 * @return void
	 */
	public function testAnActionCarriesItsFormsInputs(): void {
		$action = ['action' => 'close', 'inputs' => []];
		self::assertSame($action, $this->forms->withForm(action: $action, form: null));

		$form = ['properties' => ['outcome', 'note'], 'required' => ['outcome']];
		$published = $this->forms->withForm(action: $action, form: $form);

		self::assertSame(
			[['field' => 'outcome', 'required' => true], ['field' => 'note', 'required' => false]],
			$published['inputs']
		);
		self::assertSame($form, $published['form']);
		self::assertSame('close', $published['action']);
	}//end testAnActionCarriesItsFormsInputs()

	/**
	 * Values the form declares, with every required one present, are accepted as given.
	 *
	 * @return void
	 */
	public function testDeclaredValuesAreAccepted(): void {
		$form = ['properties' => ['outcome', 'note'], 'required' => ['outcome']];
		$data = ['outcome' => 'granted', 'note' => ''];

		self::assertSame($data, $this->forms->acceptedValues(form: $form, data: $data, action: 'close'));
		self::assertSame([], $this->forms->acceptedValues(form: null, data: [], action: 'close'));
	}//end testDeclaredValuesAreAccepted()

	/**
	 * A value the form does not declare is refused and named.
	 *
	 * @return void
	 */
	public function testAnUndeclaredValueIsRefusedAndNamed(): void {
		$form = ['properties' => ['outcome'], 'required' => []];

		try {
			$this->forms->acceptedValues(form: $form, data: ['outcome' => 'x', 'secret' => 1, 3 => 'y'], action: 'close');
			self::fail('An undeclared value was accepted.');
		} catch (InvalidTransitionInputException $e) {
			self::assertSame(['secret', '3'], $e->getFields());
			self::assertSame('Transition "close" does not accept input field(s): "secret", "3".', $e->getMessage());
		}
	}//end testAnUndeclaredValueIsRefusedAndNamed()

	/**
	 * A required value that is absent, null or empty is refused and named.
	 *
	 * @return void
	 */
	public function testAMissingRequiredValueIsRefusedAndNamed(): void {
		$form = ['properties' => ['outcome', 'reason', 'note'], 'required' => ['outcome', 'reason', 'note']];

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Transition "close" is missing required form value(s): "outcome", "reason", "note".');

		$this->forms->acceptedValues(form: $form, data: ['reason' => null, 'note' => ''], action: 'close');
	}//end testAMissingRequiredValueIsRefusedAndNamed()

	/**
	 * Without a form, no value is accepted and an empty post passes.
	 *
	 * @return void
	 */
	public function testWithoutAFormOnlyAnEmptyPostIsAccepted(): void {
		self::assertSame([], $this->forms->acceptedValues(form: null, data: [], action: 'close'));

		$this->expectException(InvalidTransitionInputException::class);
		$this->forms->acceptedValues(form: null, data: ['why' => 'x'], action: 'close');
	}//end testWithoutAFormOnlyAnEmptyPostIsAccepted()
}//end class
