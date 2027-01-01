<?php

/**
 * Tests for TransitionInputs: what the available actions publish about a
 * transition's declared `inputs`, and the allowlist a move's payload meets.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Exception\InvalidTransitionInputException;
use OCA\OpenRegister\Service\Lifecycle\BoundedSubmission;
use OCA\OpenRegister\Service\Lifecycle\TransitionInputs;
use OCA\OpenRegister\Service\Lifecycle\TransitionSubmission;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Service\Lifecycle\TransitionInputs::class)]
#[CoversClass(\OCA\OpenRegister\Service\Lifecycle\BoundedSubmission::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionSubmission::class)]
final class TransitionInputsTest extends TestCase {
	public function testNormaliseSkipsMalformedEntriesAndLetsALaterDeclarationWin(): void {
		$declared = (new TransitionInputs())->normalise(inputs: [
			['field' => 'reason', 'required' => true],
			'loose',
			['required' => true],
			['field' => ''],
			['field' => 'note'],
			['field' => 'reason', 'required' => false],
		]);

		self::assertSame(expected: ['reason' => false, 'note' => false], actual: $declared);
	}

	public function testPublishKeepsOrderAndAddsLabelAndOptionsOnlyWhenDeclared(): void {
		$published = (new TransitionInputs())->publish(inputs: [
			['field' => 'reason', 'required' => true, 'label' => ' Why? '],
			['field' => 'note', 'label' => '   '],
			['field' => 'route', 'options' => [['value' => 1, 'label' => ' One '], ['value' => 'x ', 'label' => '  '], ['value' => '  '], ['value' => 1.5], 'loose', ['value' => 'y']]],
			['field' => 'kind', 'options' => 'a,b'],
		]);

		self::assertSame(
			expected: [
				['field' => 'reason', 'required' => true, 'label' => 'Why?'],
				['field' => 'note', 'required' => false],
				[
					'field' => 'route',
					'required' => false,
					'options' => [
						['value' => '1', 'label' => 'One'],
						['value' => 'x ', 'label' => 'x'],
						['value' => 'y', 'label' => 'y'],
					],
				],
				['field' => 'kind', 'required' => false],
			],
			actual: $published
		);
	}

	public function testPublishLeavesOutAnInputThatIsNotOffered(): void {
		$published = (new TransitionInputs())->publish(inputs: [
			['field' => 'reason', 'required' => true],
			['field' => 'secret', 'offer' => false],
		]);

		self::assertSame(expected: [['field' => 'reason', 'required' => true]], actual: $published);
	}

	public function testAcceptReturnsADeclaredPayload(): void {
		$accepted = (new TransitionInputs())->accept(
			inputs: [['field' => 'reason', 'required' => true], ['field' => 'note']],
			submission: new TransitionSubmission(action: 'close', data: ['reason' => 'done'])
		);

		self::assertSame(expected: ['reason' => 'done'], actual: $accepted);
	}

	public function testAcceptRefusesAnUndeclaredField(): void {
		try {
			(new TransitionInputs())->accept(
				inputs: [['field' => 'reason']],
				submission: new TransitionSubmission(action: 'close', data: ['reason' => 'x', 'status' => 'open'])
			);
			self::fail(message: 'An undeclared field must be refused.');
		} catch (InvalidTransitionInputException $exception) {
			self::assertSame(expected: 'Transition "close" does not accept input field(s): "status".', actual: $exception->getMessage());
		}
	}

	public function testAcceptRefusesAMissingOrEmptyRequiredField(): void {
		$this->expectException(exception: InvalidTransitionInputException::class);
		$this->expectExceptionMessage(message: 'Transition "close" is missing required input field(s): "reason".');

		(new TransitionInputs())->accept(
			inputs: [['field' => 'reason', 'required' => true]],
			submission: new TransitionSubmission(action: 'close', data: ['reason' => ''])
		);
	}

	public function testWithNoDeclaredInputsAnyPayloadIsRefused(): void {
		$this->expectException(exception: InvalidTransitionInputException::class);

		(new TransitionInputs())->accept(inputs: [], submission: new TransitionSubmission(action: 'close', data: ['a' => 1]));
	}

	public function testMergeIntoPutsTheAcceptedValuesIntoTheObjectData(): void {
		$merged = (new TransitionInputs())->mergeInto(
			objectData: ['title' => 'Case', 'reason' => 'old'],
			bounded: new BoundedSubmission(
				inputs: [['field' => 'reason', 'required' => true]],
				submission: new TransitionSubmission(action: 'close', data: ['reason' => 'new'])
			)
		);

		self::assertSame(expected: 'Case', actual: $merged['title']);
		self::assertSame(expected: 'new', actual: $merged['reason']);
	}
}
