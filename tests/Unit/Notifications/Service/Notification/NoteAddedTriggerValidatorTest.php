<?php

/**
 * Tests for NoteAddedTriggerValidator: a `noteAdded` trigger carries only `type` and an optional `visibility`.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-rule-can-fire-when-a-note-is-added
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Notifications\Service\Notification\NoteAddedTriggerValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Notifications\Service\Notification\NoteAddedTriggerValidator::class)]
final class NoteAddedTriggerValidatorTest extends TestCase {

	/**
	 * A trigger with only its type, or with a known visibility, is valid.
	 *
	 * @return void
	 */
	public function testTypeAloneOrAKnownVisibilityIsValid(): void {
		$validator = new NoteAddedTriggerValidator();

		$this->assertSame([], $validator->validate(name: 'onNote', trigger: ['type' => 'noteAdded']));
		$this->assertSame([], $validator->validate(name: 'onNote', trigger: ['type' => 'noteAdded', 'visibility' => 'public']));
		$this->assertSame([], $validator->validate(name: 'onNote', trigger: ['type' => 'noteAdded', 'visibility' => 'internal']));
	}//end testTypeAloneOrAKnownVisibilityIsValid()

	/**
	 * Every other key is refused by name, one error each.
	 *
	 * @return void
	 */
	public function testEveryOtherKeyIsRefusedByName(): void {
		$errors = (new NoteAddedTriggerValidator())->validate(name: 'onNote', trigger: ['type' => 'noteAdded', 'author' => 'x', 'property' => 'y']);

		$this->assertSame(
			[
				['code' => 'notification-note-added-bad-key', 'message' => 'Notification "onNote" trigger.type=noteAdded accepts only trigger.visibility; got trigger.author.'],
				['code' => 'notification-note-added-bad-key', 'message' => 'Notification "onNote" trigger.type=noteAdded accepts only trigger.visibility; got trigger.property.'],
			],
			$errors
		);
	}//end testEveryOtherKeyIsRefusedByName()

	/**
	 * A visibility outside public and internal is refused, strictly (no case folding, no null).
	 *
	 * @return void
	 */
	public function testAnUnknownVisibilityIsRefused(): void {
		$validator = new NoteAddedTriggerValidator();
		$expected  = [['code' => 'notification-note-added-bad-visibility', 'message' => 'Notification "onNote" trigger.visibility must be one of [public, internal].']];

		foreach (['private', 'Public', null, 1] as $visibility) {
			$this->assertSame($expected, $validator->validate(name: 'onNote', trigger: ['type' => 'noteAdded', 'visibility' => $visibility]));
		}
	}//end testAnUnknownVisibilityIsRefused()
}//end class
