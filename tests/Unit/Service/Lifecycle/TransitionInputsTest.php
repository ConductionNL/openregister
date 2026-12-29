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
use OCA\OpenRegister\Service\Lifecycle\TransitionInputs;
use OCA\OpenRegister\Service\Lifecycle\TransitionSubmission;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Lifecycle\TransitionInputs
 */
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

		self::assertSame(['reason' => false, 'note' => false], $declared);
	}

	public function testPublishKeepsOrderAndAddsLabelAndOptionsOnlyWhenDeclared(): void {
		$published = (new TransitionInputs())->publish(inputs: [
			['field' => 'reason', 'required' => true, 'label' => ' Why? '],
			['field' => 'note', 'label' => '   '],
			['field' => 'route', 'options' => [['value' => 1, 'label' => ' One '], ['value' => 'x ', 'label' => '  '], ['value' => '  '], ['value' => 1.5], 'loose', ['value' => 'y']]],
			['field' => 'kind', 'options' => 'a,b'],
		]);

		self::assertSame(
			[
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
			$published
		);
	}

	public function testPublishLeavesOutAnInputThatIsNotOffered(): void {
		$published = (new TransitionInputs())->publish(inputs: [
			['field' => 'reason', 'required' => true],
			['field' => 'secret', 'offer' => false],
		]);

		self::assertSame([['field' => 'reason', 'required' => true]], $published);
	}

	public function testAcceptReturnsADeclaredPayload(): void {
		$accepted = (new TransitionInputs())->accept(
			inputs: [['field' => 'reason', 'required' => true], ['field' => 'note']],
			submission: new TransitionSubmission(action: 'close', data: ['reason' => 'done'])
		);

		self::assertSame(['reason' => 'done'], $accepted);
	}

	public function testAcceptRefusesAnUndeclaredField(): void {
		try {
			(new TransitionInputs())->accept(
				inputs: [['field' => 'reason']],
				submission: new TransitionSubmission(action: 'close', data: ['reason' => 'x', 'status' => 'open'])
			);
			self::fail('An undeclared field must be refused.');
		} catch (InvalidTransitionInputException $exception) {
			self::assertSame('Transition "close" does not accept input field(s): "status".', $exception->getMessage());
		}
	}

	public function testAcceptRefusesAMissingOrEmptyRequiredField(): void {
		$this->expectException(InvalidTransitionInputException::class);
		$this->expectExceptionMessage('Transition "close" is missing required input field(s): "reason".');

		(new TransitionInputs())->accept(
			inputs: [['field' => 'reason', 'required' => true]],
			submission: new TransitionSubmission(action: 'close', data: ['reason' => ''])
		);
	}

	public function testWithNoDeclaredInputsAnyPayloadIsRefused(): void {
		$this->expectException(InvalidTransitionInputException::class);

		(new TransitionInputs())->accept(inputs: [], submission: new TransitionSubmission(action: 'close', data: ['a' => 1]));
	}

	public function testMergeIntoPutsTheAcceptedValuesIntoTheObjectData(): void {
		$merged = (new TransitionInputs())->mergeInto(
			objectData: ['title' => 'Case', 'reason' => 'old'],
			inputs: [['field' => 'reason', 'required' => true]],
			submission: new TransitionSubmission(action: 'close', data: ['reason' => 'new'])
		);

		self::assertSame('Case', $merged['title']);
		self::assertSame('new', $merged['reason']);
	}
}
