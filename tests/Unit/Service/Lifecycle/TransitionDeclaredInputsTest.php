<?php

/**
 * Unit tests for TransitionDeclaredInputs.
 *
 * Pins the published `inputs` shape (labels, options, offer: false, a
 * repeated field) and the payload allowlist (undeclared fields, missing
 * required fields, malformed declarations, the merge into the object data).
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Exception\InvalidTransitionInputException;
use OCA\OpenRegister\Service\Lifecycle\TransitionDeclaredInputs;
use OCA\OpenRegister\Service\Lifecycle\TransitionSubmission;
use PHPUnit\Framework\TestCase;

/**
 * The declared inputs of a transition, published and accepted.
 */
class TransitionDeclaredInputsTest extends TestCase {

	/**
	 * Options: blank or non-scalar values drop, ints are stringified, a blank label
	 * falls back to the value, and an `options` that is not a list publishes none.
	 *
	 * @return void
	 */
	public function testOptionsAreNormalised(): void {
		$inputs = new TransitionDeclaredInputs();

		$published = $inputs->publishedInputs(
			inputs: [
				[
					'field' => 'reason',
					'options' => [
						['value' => 1, 'label' => ' One '],
						['value' => 'x ', 'label' => '  '],
						['value' => '  '],
						['value' => 1.5],
						'loose',
						['value' => 'y'],
					],
				],
				[
					'field' => 'note',
					'options' => 'a,b',
				],
			]
		);

		$this->assertSame(
			expected: [
				[
					'field' => 'reason',
					'required' => false,
					'options' => [
						['value' => '1', 'label' => 'One'],
						['value' => 'x ', 'label' => 'x'],
						['value' => 'y', 'label' => 'y'],
					],
				],
				[
					'field' => 'note',
					'required' => false,
				],
			],
			actual: $published
		);
	}//end testOptionsAreNormalised()

	/**
	 * A trimmed label is published, `offer: false` hides a field, a later declaration of
	 * a field replaces an earlier one, and malformed entries are not published.
	 *
	 * @return void
	 */
	public function testPublishedShapeFollowsTheDeclaration(): void {
		$inputs = new TransitionDeclaredInputs();

		$published = $inputs->publishedInputs(
			inputs: [
				['field' => 'reason', 'required' => true, 'label' => '  Why  '],
				['field' => 'secret', 'offer' => false],
				'loose',
				['required' => true],
				['field' => 'date', 'required' => true, 'label' => ' '],
				['field' => 'date', 'required' => false],
			]
		);

		$this->assertSame(
			expected: [
				['field' => 'reason', 'required' => true, 'label' => 'Why'],
				['field' => 'date', 'required' => false],
			],
			actual: $published
		);
	}//end testPublishedShapeFollowsTheDeclaration()

	/**
	 * Malformed declarations are skipped, and a repeated field keeps its last `required` flag.
	 *
	 * @return void
	 */
	public function testDeclaredInputsAreNormalised(): void {
		$inputs = new TransitionDeclaredInputs();

		$this->assertSame(
			expected: ['reason' => true, 'note' => false],
			actual: $inputs->normaliseDeclaredInputs(
				inputs: ['x', ['field' => ''], ['field' => 'reason'], ['field' => 'note', 'required' => 0], ['field' => 'reason', 'required' => true]]
			)
		);
	}//end testDeclaredInputsAreNormalised()

	/**
	 * A payload of only declared fields is accepted as it is, even when an optional field is absent.
	 *
	 * @return void
	 */
	public function testDeclaredPayloadIsAccepted(): void {
		$inputs = new TransitionDeclaredInputs();

		$accepted = $inputs->acceptInputs(
			inputs: [['field' => 'reason', 'required' => true], ['field' => 'note']],
			submission: new TransitionSubmission(action: 'close', data: ['reason' => 'done'])
		);

		$this->assertSame(expected: ['reason' => 'done'], actual: $accepted);
	}//end testDeclaredPayloadIsAccepted()

	/**
	 * An undeclared field is refused, naming the action and the field.
	 *
	 * @return void
	 */
	public function testUndeclaredFieldIsRefused(): void {
		$inputs = new TransitionDeclaredInputs();

		try {
			$inputs->acceptInputs(
				inputs: [['field' => 'reason']],
				submission: new TransitionSubmission(action: 'close', data: ['reason' => 'done', 'status' => 'open'])
			);
			$this->fail(message: 'An undeclared field must be refused.');
		} catch (InvalidTransitionInputException $exception) {
			$this->assertSame(expected: 'Transition "close" does not accept input field(s): "status".', actual: $exception->getMessage());
			$this->assertSame(expected: ['status'], actual: $exception->getFields());
		}
	}//end testUndeclaredFieldIsRefused()

	/**
	 * A required field that is absent or an empty string is refused.
	 *
	 * @return void
	 */
	public function testMissingRequiredFieldIsRefused(): void {
		$inputs = new TransitionDeclaredInputs();

		try {
			$inputs->acceptInputs(
				inputs: [['field' => 'reason', 'required' => true], ['field' => 'date', 'required' => true]],
				submission: new TransitionSubmission(action: 'close', data: ['reason' => ''])
			);
			$this->fail(message: 'A missing required field must be refused.');
		} catch (InvalidTransitionInputException $exception) {
			$this->assertSame(expected: 'Transition "close" is missing required input field(s): "reason", "date".', actual: $exception->getMessage());
			$this->assertSame(expected: ['reason', 'date'], actual: $exception->getFields());
		}
	}//end testMissingRequiredFieldIsRefused()

	/**
	 * A transition without inputs refuses any payload.
	 *
	 * @return void
	 */
	public function testNoInputsRefusesAnyPayload(): void {
		$this->expectException(exception: InvalidTransitionInputException::class);

		(new TransitionDeclaredInputs())->acceptInputs(inputs: [], submission: new TransitionSubmission(action: 'close', data: ['reason' => 'x']));
	}//end testNoInputsRefusesAnyPayload()

	/**
	 * The accepted values are merged into the object's data, keeping the fields the payload does not name.
	 *
	 * @return void
	 */
	public function testAcceptedValuesAreMergedIntoTheObject(): void {
		$inputs = new TransitionDeclaredInputs();

		$merged = $inputs->merged(
			objectData: ['title' => 'Case', 'reason' => 'old'],
			inputs: [['field' => 'reason']],
			submission: new TransitionSubmission(action: 'close', data: ['reason' => 'new'])
		);

		$this->assertSame(expected: ['title' => 'Case', 'reason' => 'new'], actual: $merged);
	}//end testAcceptedValuesAreMergedIntoTheObject()
}//end class
