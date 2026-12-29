<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Only recipients who may read the object pass, and the check fails closed.
 *
 * @spec openspec/specs/notificatie-engine/spec.md#scenario-a-watcher-who-lost-access-is-not-told
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Notifications\Service\Notification\ReadableRecipients;
use OCA\OpenRegister\Notifications\Service\Notification\ReadTarget;
use OCA\OpenRegister\Service\Object\ObjectReadRights;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionCheckOptions;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

#[CoversClass(ReadableRecipients::class)]
#[UsesClass(ReadTarget::class)]
#[UsesClass(ObjectEntity::class)]
#[UsesClass(Schema::class)]
#[UsesClass(ObjectReadRights::class)]
#[UsesClass(PermissionAsk::class)]
#[UsesClass(PermissionCheckOptions::class)]
class ReadableRecipientsTest extends TestCase {

	private function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('o-1');
		$object->setOwner('owner');

		return $object;
	}

	public function testEachUserIsAskedReadOnTheObjectAndOnlyReadersPass(): void {
		$schema = new Schema();
		$object = $this->object();
		$asked = [];
		$permissions = $this->createMock(PermissionHandlerInterface::class);
		$permissions->method('hasPermission')->willReturnCallback(
			static function (PermissionAsk $ask, bool $_rbac = true) use (&$asked): bool {
				$asked[] = [$ask->action, $ask->userId, $ask->objectOwner, $_rbac, $ask->object?->getUuid()];
				return $ask->userId !== 'lost';
			}
		);

		$readable = new ReadableRecipients(logger: new NullLogger(), permissions: new ObjectReadRights($permissions));
		$kept     = $readable->filter(['a', 'lost', 'b'], new ReadTarget($object, $schema));

		$this->assertSame(['a', 'b'], $kept);
		$this->assertSame(['read', 'lost', 'owner', true, 'o-1'], $asked[1]);
		$this->assertCount(3, $asked);
	}

	public function testACheckThatThrowsDropsThatUser(): void {
		$permissions = $this->createMock(PermissionHandlerInterface::class);
		$permissions->method('hasPermission')->willReturnCallback(
			static function (PermissionAsk $ask): bool {
				if ($ask->userId === 'boom') {
					throw new RuntimeException('no schema');
				}

				return true;
			}
		);

		$readable = new ReadableRecipients(logger: new NullLogger(), permissions: new ObjectReadRights($permissions));
		$kept     = $readable->filter(['boom', 'ok'], new ReadTarget($this->object(), new Schema()));

		$this->assertSame(['ok'], $kept);
	}

	public function testWithoutAPermissionHandlerNobodyPasses(): void {
		$this->assertSame([], (new ReadableRecipients(logger: new NullLogger()))->filter(['a'], new ReadTarget($this->object(), new Schema())));
	}

	public function testNoRecipientsAskNothing(): void {
		$permissions = $this->createMock(PermissionHandlerInterface::class);
		$permissions->expects($this->never())->method($this->anything());

		$readable = new ReadableRecipients(logger: new NullLogger(), permissions: new ObjectReadRights($permissions));

		$this->assertSame([], $readable->filter([], new ReadTarget($this->object(), new Schema())));
	}
}//end class
