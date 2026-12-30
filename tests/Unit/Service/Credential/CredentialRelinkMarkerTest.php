<?php

/**
 * CredentialRelinkMarkerTest: a lost grant moves the credential to relink_needed and is announced.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\CredentialRelinkRequiredEvent;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Credential\CredentialMetadataMirror;
use OCA\OpenRegister\Service\Credential\CredentialRelinkMarker;
use OCA\OpenRegister\Service\Credential\CredentialRelinkNotifier;
use OCA\OpenRegister\Service\Credential\OAuth2RefreshTarget;
use OCA\OpenRegister\Service\Credential\TokenSetAddress;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Credential\CredentialRelinkMarker::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\CredentialMetadataMirror::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\OAuth2RefreshTarget::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\TokenSetAddress::class)]
final class CredentialRelinkMarkerTest extends TestCase {

	public function testTheStatusAndReasonAreWrittenAndTheOwnerIsToldOnce(): void {
		$stored = new ObjectEntity();
		$stored->setUuid('cred-uuid');
		$stored->setObject(['name' => 'Mastodon', 'status' => 'active']);
		$saved = [];
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willReturn($stored);
		$objects->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object) use (&$saved): ObjectEntity {
				$saved = $object;
				return new ObjectEntity();
			}
		);
		$events = [];
		$notifier = $this->createMock(CredentialRelinkNotifier::class);
		$notifier->expects($this->once())->method('announce')->willReturnCallback(
			function (CredentialRelinkRequiredEvent $event) use (&$events): void {
				$events[] = [$event->getCredentialId(), $event->getProvider(), $event->getOwner(), $event->getReason()];
			}
		);
		$mirror = new CredentialMetadataMirror(objectService: $objects, logger: $this->createMock(LoggerInterface::class));
		$target = new OAuth2RefreshTarget(
			credential: ['provider' => 'mastodon', 'owner' => 'alice'],
			provider: [],
			address: new TokenSetAddress(credentialId: 'cred-1', scope: 'personal'),
			actingUserId: null
		);

		(new CredentialRelinkMarker(mirror: $mirror, notifier: $notifier))->mark(target: $target, reason: 'invalid_grant');

		$this->assertSame('relink_needed', $saved['status']);
		$this->assertSame('invalid_grant', $saved['lastError']);
		$this->assertSame('Mastodon', $saved['name']);
		$this->assertSame([['cred-1', 'mastodon', 'alice', 'invalid_grant']], $events);
	}//end testTheStatusAndReasonAreWrittenAndTheOwnerIsToldOnce()

	public function testACredentialWithoutProviderOrOwnerIsAnnouncedWithEmptyNames(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willReturn(null);
		$events = [];
		$notifier = $this->createMock(CredentialRelinkNotifier::class);
		$notifier->method('announce')->willReturnCallback(
			function (CredentialRelinkRequiredEvent $event) use (&$events): void {
				$events[] = [$event->getProvider(), $event->getOwner(), $event->getReason()];
			}
		);
		$mirror = new CredentialMetadataMirror(objectService: $objects, logger: $this->createMock(LoggerInterface::class));
		$target = new OAuth2RefreshTarget(credential: [], provider: [], address: new TokenSetAddress(credentialId: 'cred-2', scope: 'personal'), actingUserId: null);

		(new CredentialRelinkMarker(mirror: $mirror, notifier: $notifier))->mark(target: $target, reason: 'no_refresh_token');

		$this->assertSame([['', '', 'no_refresh_token']], $events);
	}//end testACredentialWithoutProviderOrOwnerIsAnnouncedWithEmptyNames()
}//end class
