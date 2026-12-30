<?php

/**
 * Core's listener table answers each declared slot's lines and refuses an unknown slot.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use InvalidArgumentException;
use OCA\OpenRegister\Listener\CoreListenerRegistrar;
use OCA\OpenRegister\Listener\CoreListenerSlots;
use OCA\OpenRegister\Tests\Unit\AppHost\RecordingRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Listener\CoreListenerSlots::class)]
final class CoreListenerSlotsTest extends TestCase {

	/**
	 * Every slot holds (event, listener) pairs of existing classes, and linesOf answers them as declared.
	 *
	 * @return void
	 */
	public function testEverySlotNamesExistingClassesInItsOrder(): void {
		self::assertNotEmpty(actual: CoreListenerSlots::SLOTS);
		foreach (CoreListenerSlots::SLOTS as $slot => $lines) {
			self::assertNotEmpty(actual: $lines, message: $slot);
			foreach ($lines as [$event, $listener]) {
				self::assertTrue(condition: class_exists($event) || interface_exists($event), message: $slot . ': ' . $event);
				self::assertTrue(condition: class_exists($listener), message: $slot . ': ' . $listener);
			}

			self::assertSame(expected: $lines, actual: CoreListenerSlots::linesOf(slot: $slot));
		}
	}//end testEverySlotNamesExistingClassesInItsOrder()

	/**
	 * The registrar registers exactly the table's lines for a slot.
	 *
	 * @return void
	 */
	public function testTheRegistrarRegistersTheTablesLines(): void {
		foreach (array_keys(CoreListenerSlots::SLOTS) as $slot) {
			$context = new RecordingRegistrationContext();
			CoreListenerRegistrar::slot(context: $context, slot: $slot);
			$expected = array_map(static fn (array $line): array => ['event' => $line[0], 'listener' => $line[1]], CoreListenerSlots::linesOf(slot: $slot));
			self::assertSame(expected: $expected, actual: $context->listeners, message: $slot);
		}
	}//end testTheRegistrarRegistersTheTablesLines()

	/**
	 * An undeclared slot is refused by name.
	 *
	 * @return void
	 */
	public function testAnUnknownSlotIsRefused(): void {
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'Unknown Core listener slot "nope"');
		CoreListenerSlots::linesOf(slot: 'nope');
	}//end testAnUnknownSlotIsRefused()
}//end class
