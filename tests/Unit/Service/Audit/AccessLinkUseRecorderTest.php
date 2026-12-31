<?php

/**
 * Tests for AccessLinkUseRecorder.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Audit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

use DateTime;
use OCA\OpenRegister\Db\AccessLink;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Kernel\Contracts\Core\Audit\EventRecorderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\AccessLinkUseRecorderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\UsedAccessLink;
use OCA\OpenRegister\Service\Audit\AccessLinkUseRecorder;
use OCA\OpenRegister\Service\Sharing\AccessLinkUse;
use OCA\OpenRegister\Tests\Support\AuditTrailEvents;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Audit\AccessLinkUseRecorder::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sharing\AccessLinkUse::class)]
#[UsesClass(\OCA\OpenRegister\Db\AccessLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\NamedActor::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\ObjectAuditEventOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class AccessLinkUseRecorderTest extends TestCase {

	/**
	 * A link with a label, two capabilities and an object subject.
	 *
	 * @param string|null $label The link's label.
	 *
	 * @return UsedAccessLink The link, as a use of it is recorded under.
	 */
	private function link(?string $label = 'Advice request'): UsedAccessLink {
		$link = new AccessLink();
		$link->setUuid('7a1f0f2e-0000-4000-8000-000000000001');
		$link->setSubjectType(AccessLink::SUBJECT_OBJECT);
		$link->setSubjectId('object-uuid');
		$link->setCapabilities('read,upload');
		$link->setLabel($label);
		$link->setCreatedBy('owner');
		$link->setExpiresAt(new DateTime('+1 day'));

		return $link->usedAs();
	}//end link()

	/**
	 * The recorder is the audit trail's side of the Core port.
	 *
	 * @return void
	 */
	public function testItImplementsThePortCoreOwns(): void {
		$recorder = new AccessLinkUseRecorder(auditTrail: $this->createMock(EventRecorderInterface::class));

		$this->assertInstanceOf(AccessLinkUseRecorderInterface::class, $recorder);
	}//end testItImplementsThePortCoreOwns()

	/**
	 * One object entry, the link as the actor, the link's own keys over the caller's.
	 *
	 * @return void
	 */
	public function testAUseWritesOneObjectEntryNamingTheLink(): void {
		$object = new ObjectEntity();
		$trail  = $this->createMock(EventRecorderInterface::class);
		$trail->expects($this->once())
			->method('recordObjectEvent')
			->with(
				AuditTrailEvents::matching(
					[
						$object,
						'accessLink.upload',
						[
							'fileName' => 'advies.pdf',
							'subjectId' => 'object-uuid',
							'accessLink' => '7a1f0f2e-0000-4000-8000-000000000001',
							'capabilities' => ['read', 'upload'],
							'subjectType' => 'object',
							'ipAddress' => '198.51.100.7',
						],
						'link:7a1f0f2e-0000-4000-8000-000000000001',
						'Advice request',
						'198.51.100.7',
					]
				)
			)
			->willReturn(new AuditTrail());

		(new AccessLinkUseRecorder(auditTrail: $trail))->recordLinkUse(
			link: $this->link(),
			use: new AccessLinkUse(
				act: 'accessLink.upload',
				object: $object,
				ipAddress: '198.51.100.7',
				context: ['fileName' => 'advies.pdf', 'subjectId' => 'caller-said-something-else']
			)
		);
	}//end testAUseWritesOneObjectEntryNamingTheLink()

	/**
	 * A link used four times leaves four entries, each naming the link, the act and the calling address.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/public-access-links/spec.md#scenario-a-wrong-publication-can-be-reconstructed
	 */
	public function testALinkUsedFourTimesLeavesFourEntriesNamingTheLinkTheActAndTheAddress(): void {
		$object   = new ObjectEntity();
		$recorded = [];
		$trail    = $this->createMock(EventRecorderInterface::class);
		$trail->expects($this->exactly(4))->method('recordObjectEvent')->willReturnCallback(
			function ($event) use (&$recorded): AuditTrail {
				$recorded[] = [$event->action, $event->options->actor->id, $event->options->ipAddress];

				return new AuditTrail();
			}
		);
		$recorder = new AccessLinkUseRecorder(auditTrail: $trail);
		$uses     = [
			['accessLink.read', '198.51.100.1'],
			['accessLink.read', '198.51.100.2'],
			['accessLink.upload', '198.51.100.2'],
			['accessLink.read', '198.51.100.3'],
		];

		foreach ($uses as [$act, $address]) {
			$recorder->recordLinkUse(link: $this->link(), use: new AccessLinkUse(act: $act, object: $object, ipAddress: $address, context: []));
		}

		$link = 'link:7a1f0f2e-0000-4000-8000-000000000001';
		$this->assertSame(
			[
				['accessLink.read', $link, '198.51.100.1'],
				['accessLink.read', $link, '198.51.100.2'],
				['accessLink.upload', $link, '198.51.100.2'],
				['accessLink.read', $link, '198.51.100.3'],
			],
			$recorded
		);
	}//end testALinkUsedFourTimesLeavesFourEntriesNamingTheLinkTheActAndTheAddress()

	/**
	 * A use without an object writes nothing.
	 *
	 * @return void
	 */
	public function testAUseWithoutAnObjectWritesNothing(): void {
		$trail = $this->createMock(EventRecorderInterface::class);
		$trail->expects($this->never())->method('recordObjectEvent');

		(new AccessLinkUseRecorder(auditTrail: $trail))->recordLinkUse(link: $this->link(), use: new AccessLinkUse(act: 'accessLink.read'));
	}//end testAUseWithoutAnObjectWritesNothing()

	/**
	 * A failed write reaches the caller, which decides what the use still means.
	 *
	 * @return void
	 */
	public function testAFailedWriteIsThrownToTheCaller(): void {
		$trail = $this->createMock(EventRecorderInterface::class);
		$trail->method('recordObjectEvent')->willThrowException(new RuntimeException('db down'));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('db down');

		(new AccessLinkUseRecorder(auditTrail: $trail))->recordLinkUse(
			link: $this->link(),
			use: new AccessLinkUse(act: 'accessLink.read', object: new ObjectEntity())
		);
	}//end testAFailedWriteIsThrownToTheCaller()
}//end class
