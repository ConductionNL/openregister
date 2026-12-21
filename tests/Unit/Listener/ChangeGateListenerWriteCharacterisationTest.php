<?php

/**
 * Characterisation of which pre-write events the change gate judges and the fields it sees changed.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Listener\ChangeGateListener;
use OCA\OpenRegister\Listener\Support\ChangeGateFieldDiff;
use OCA\OpenRegister\Listener\Support\GatedWrite;
use OCA\OpenRegister\Service\Task\ChangeGateDeclaration;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Pins gatedWriteOf() and changedFields().
 */
class ChangeGateListenerWriteCharacterisationTest extends TestCase {

	private static function object(array $data): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('u-1');
		$object->setObject($data);

		return $object;
	}

	private static function writeOf(Event $event): ?GatedWrite {
		return (new ReflectionMethod(ChangeGateListener::class, 'gatedWriteOf'))->invoke(null, $event);
	}

	private static function changes(ObjectEntity $written, ?ObjectEntity $stored): array {
		return (new ChangeGateFieldDiff())->changedFields(written: $written, stored: $stored);
	}

	public function testALiveCreateIsJudged(): void {
		$object = self::object(data: ['a' => 1]);
		$write  = self::writeOf(new ObjectCreatingEvent($object));

		self::assertSame(ChangeGateDeclaration::ON_CREATE, $write?->operation);
		self::assertSame($object, $write?->written);
		self::assertNull($write?->stored);
	}

	public function testALiveUpdateWithAStoredObjectIsJudged(): void {
		$new   = self::object(data: ['a' => 2]);
		$old   = self::object(data: ['a' => 1]);
		$write = self::writeOf(new ObjectUpdatingEvent($new, $old));

		self::assertSame(ChangeGateDeclaration::ON_UPDATE, $write?->operation);
		self::assertSame($new, $write?->written);
		self::assertSame($old, $write?->stored);
	}

	public function testStoppedEventsUpdatesWithoutAStoredObjectAndOtherEventsAreNot(): void {
		$create = new ObjectCreatingEvent(self::object(data: []));
		$create->stopPropagation();
		$update = new ObjectUpdatingEvent(self::object(data: []), self::object(data: []));
		$update->stopPropagation();

		self::assertNull(self::writeOf($create));
		self::assertNull(self::writeOf($update));
		self::assertNull(self::writeOf(new ObjectUpdatingEvent(self::object(data: []))));
		self::assertNull(self::writeOf(new Event()));
	}

	public function testACreateChangesEveryOwnField(): void {
		$written = self::object(data: ['id' => 9, 'uuid' => 'x', '@self' => [], 'a' => 1, 'b' => null]);

		self::assertSame(['a' => 1, 'b' => null], self::changes($written, null));
	}

	public function testAnUpdateChangesAddedAlteredAndRemovedFields(): void {
		$written = self::object(data: ['same' => 1, 'altered' => '2', 'added' => true]);
		$stored  = self::object(data: ['same' => 1, 'altered' => 2, 'removed' => 'x']);

		self::assertSame(['altered' => '2', 'added' => true, 'removed' => null], self::changes($written, $stored));
		self::assertSame([], self::changes($stored, $stored));
	}
}//end class
