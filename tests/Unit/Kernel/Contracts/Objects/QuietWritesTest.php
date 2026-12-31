<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Objects;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Kernel\Contracts\Objects\QuietWrites;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The quiet-write scope, and the object events that read it when they are made.
 *
 * @spec openspec/changes/flow-runs-can-suppress-events/specs/object-events/spec.md
 */
class QuietWritesTest extends TestCase {

	public function testEventsMadeInsideTheScopeAreQuiet(): void {
		$quiet  = new QuietWrites();
		$object = new ObjectEntity();

		$events = $quiet->during(operation: static fn (): array => [
			new ObjectCreatedEvent(object: $object),
			new ObjectUpdatedEvent(newObject: $object, oldObject: $object),
			new ObjectDeletedEvent(object: $object),
		]);

		foreach ($events as $event) {
			$this->assertTrue(condition: $event->isQuiet(), message: get_class($event));
			// The flag travels with the event: a listener run later still sees it.
			$this->assertTrue(condition: $quiet->silences(event: $event));
		}
	}

	public function testEventsMadeOutsideTheScopeAreNotQuiet(): void {
		$object = new ObjectEntity();
		$quiet  = new QuietWrites();

		$this->assertFalse(condition: (new ObjectCreatedEvent(object: $object))->isQuiet());
		$this->assertFalse(condition: (new ObjectUpdatedEvent(newObject: $object))->isQuiet());
		$this->assertFalse(condition: $quiet->silences(event: new ObjectCreatedEvent(object: $object)));
	}

	public function testAnyEventDispatchedInsideTheScopeIsSilenced(): void {
		$quiet = new QuietWrites();

		$this->assertFalse(condition: $quiet->silences(event: new Event()));
		$this->assertTrue(condition: $quiet->during(operation: static fn (): bool => $quiet->silences(event: new Event())));
	}

	public function testAFailingWriteClosesTheScope(): void {
		$quiet = new QuietWrites();

		try {
			$quiet->during(operation: static function (): void {
				throw new RuntimeException('write failed');
			});
		} catch (RuntimeException) {
			// The write failed; what matters is the scope after it.
		}

		$this->assertFalse(condition: $quiet->active());
		$this->assertFalse(condition: (new ObjectCreatedEvent(object: new ObjectEntity()))->isQuiet());
	}

	public function testNestedScopesStayQuietUntilTheOuterOneCloses(): void {
		$quiet = new QuietWrites();

		$quiet->during(operation: function () use ($quiet): void {
			$quiet->during(operation: static fn (): null => null);
			$this->assertTrue(condition: $quiet->active());
		});

		$this->assertFalse(condition: $quiet->active());
	}
}
