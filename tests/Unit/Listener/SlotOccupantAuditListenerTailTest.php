<?php

/**
 * Tail test for SlotOccupantAuditListener: a link without register and schema ids stands in with none.
 *
 * When the object cannot be read and the link names no register or schema,
 * the audited stand-in carries no register and no schema rather than an
 * invented id.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\ContactLink;
use OCA\OpenRegister\Event\PersonLinkedEvent;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Listener\SlotOccupantAuditListener;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

use PHPUnit\Framework\Attributes\UsesClass;
#[CoversClass(SlotOccupantAuditListener::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\NamedActor::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\ObjectAuditEventOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\ContactLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Event\AbstractPersonLinkEvent::class)]
#[UsesClass(PersonLinkedEvent::class)]
final class SlotOccupantAuditListenerTailTest extends TestCase {

	public function testALinkWithoutRegisterAndSchemaStandsInWithNone(): void {
		$link = new ContactLink();
		$link->setObjectUuid('5107a000-0000-4000-8000-0000000000aa');
		$link->setContactUid(ContactLink::USER_UID_PREFIX . 'ana');
		$link->setUserId('ana');
		$link->setRole('behandelaar');

		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('findSilent')->willThrowException(new RuntimeException('gone'));
		$recorded = [];
		$audit = $this->createMock(AuditTrailMapperInterface::class);
		$audit->method('recordObjectEvent')->willReturnCallback(
			static function (ObjectAuditEvent $event) use (&$recorded): AuditTrail {
				$recorded[] = $event;
				return new AuditTrail();
			}
		);

		(new SlotOccupantAuditListener(objects: $objects, audit: $audit, logger: new NullLogger()))->handle(new PersonLinkedEvent(link: $link));

		$this->assertCount(1, $recorded);
		$this->assertNull($recorded[0]->object->getRegister());
		$this->assertNull($recorded[0]->object->getSchema());
	}
}
