<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Notification;

use OCA\OpenRegister\Service\Notification\UpdatedDataChanges;
use PHPUnit\Framework\TestCase;

/**
 * The change set of one update: what it set and removed, and the data it left.
 */
class UpdatedDataChangesTest extends TestCase {

	public function testTheChangeSetHoldsOnlyWhatTheUpdateChanged(): void {
		$changes = UpdatedDataChanges::between(
			oldData: ['title' => 'Winter Court', 'notes' => 'one', 'paidAt' => null, 'gone' => 'x'],
			newData: ['title' => 'Winter Court', 'notes' => 'two', 'paidAt' => '2026-12-07', 'added' => [1, 2]]
		);

		self::assertSame(['notes' => 'two', 'paidAt' => '2026-12-07', 'added' => [1, 2]], $changes['set']);
		self::assertSame(['gone'], $changes['unset']);
	}

	public function testAnUnchangedUpdateHasAnEmptyChangeSet(): void {
		$data = ['title' => 'Winter Court', 'tags' => ['a']];

		self::assertSame(['set' => [], 'unset' => []], UpdatedDataChanges::between(oldData: $data, newData: $data));
	}

	public function testApplyingTheChangeSetGivesTheDataTheUpdateLeft(): void {
		$old = ['title' => 'Winter Court', 'notes' => 'one', 'gone' => 'x'];
		$new = ['title' => 'Winter Court', 'notes' => 'two', 'reminderAt' => '2026-12-07'];

		$rebuilt = UpdatedDataChanges::applyTo(oldData: $old, changes: UpdatedDataChanges::between(oldData: $old, newData: $new));

		self::assertEqualsCanonicalizing($new, $rebuilt);
		self::assertArrayNotHasKey('gone', $rebuilt);
	}

	public function testSomethingThatIsNotAChangeSetGivesNull(): void {
		self::assertNull(UpdatedDataChanges::applyTo(oldData: ['a' => 1], changes: null));
		self::assertNull(UpdatedDataChanges::applyTo(oldData: ['a' => 1], changes: ['set' => ['a' => 2]]));
		self::assertNull(UpdatedDataChanges::applyTo(oldData: ['a' => 1], changes: 'set'));
	}
}
