<?php

/**
 * Core's slot table hands each slot's (event, listener) lines back in their order.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use InvalidArgumentException;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Listener\CoreListenerRegistrar;
use OCA\OpenRegister\Listener\CoreListenerSlots;
use OCA\OpenRegister\Listener\PlatformShareRoutingListener;
use OCA\OpenRegister\Listener\ObjectFolderReshareGuard;
use OCA\OpenRegister\Listener\UniqueConstraintListener;
use OCA\OpenRegister\Tests\Unit\AppHost\RecordingRegistrationContext;
use OCP\Share\Events\BeforeShareCreatedEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Listener\CoreListenerSlots::class)]
final class CoreListenerSlotsTest extends TestCase {

	/**
	 * A slot with two lines on one event keeps both, in their declared order.
	 *
	 * @return void
	 */
	public function testASlotKeepsItsLinesInOrder(): void {
		$this->assertSame(
			expected: [
				[BeforeShareCreatedEvent::class, PlatformShareRoutingListener::class],
				[BeforeShareCreatedEvent::class, ObjectFolderReshareGuard::class],
			],
			actual: (new CoreListenerSlots())->linesOf(slot: 'platformShareRouting')
		);
	}//end testASlotKeepsItsLinesInOrder()

	/**
	 * The unique-constraints slot holds the create and the update line of its listener.
	 *
	 * @return void
	 */
	public function testTheUniqueConstraintsSlotHoldsCreateThenUpdate(): void {
		$this->assertSame(
			expected: [
				[ObjectCreatingEvent::class, UniqueConstraintListener::class],
				[ObjectUpdatingEvent::class, UniqueConstraintListener::class],
			],
			actual: (new CoreListenerSlots())->linesOf(slot: 'uniqueConstraints')
		);
	}//end testTheUniqueConstraintsSlotHoldsCreateThenUpdate()

	/**
	 * A slot the table does not declare is refused, naming the slot.
	 *
	 * @return void
	 */
	public function testAnUndeclaredSlotIsRefused(): void {
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'Unknown Core listener slot "noSuchSlot"');

		(new CoreListenerSlots())->linesOf(slot: 'noSuchSlot');
	}//end testAnUndeclaredSlotIsRefused()

	/**
	 * The registrar registers exactly the table's lines for a slot, in their order.
	 *
	 * @return void
	 */
	public function testTheRegistrarRegistersTheTablesLines(): void {
		foreach (['platformShareRouting', 'uniqueConstraints'] as $slot) {
			$context = new RecordingRegistrationContext();
			CoreListenerRegistrar::slot(context: $context, slot: $slot);
			$expected = array_map(
				static fn (array $line): array => ['event' => $line[0], 'listener' => $line[1]],
				(new CoreListenerSlots())->linesOf(slot: $slot)
			);
			$this->assertSame(expected: $expected, actual: $context->listeners, message: $slot);
		}
	}//end testTheRegistrarRegistersTheTablesLines()
}//end class
