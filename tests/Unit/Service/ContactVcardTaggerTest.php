<?php

/**
 * ContactVcardTagger: tagging and untagging the vCard behind a contact link.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of a helper split out of ContactService.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use Exception;
use OCA\DAV\CardDAV\CardDavBackend;
use OCA\OpenRegister\Db\ContactLink;
use OCA\OpenRegister\Service\ContactPlacement;
use OCA\OpenRegister\Service\ContactVcardTagger;
use OCA\OpenRegister\Service\LinkSessionRuntime;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Sabre\VObject\Component\VCard;

/**
 * Tests for ContactVcardTagger.
 */
class ContactVcardTaggerTest extends TestCase {

	private const CARD = "BEGIN:VCARD\r\nVERSION:3.0\r\nUID:u-1\r\nFN:Jan\r\nX-OPENREGISTER-OBJECT:obj-1\r\nX-OPENREGISTER-ROLE:old\r\nEND:VCARD\r\n";

	/**
	 * @var CardDavBackend&MockObject
	 */
	private CardDavBackend&MockObject $cardDav;

	/**
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	private ContactVcardTagger $tagger;

	protected function setUp(): void {
		$this->cardDav = $this->createMock(CardDavBackend::class);
		$this->logger  = $this->createMock(LoggerInterface::class);
		$this->tagger  = new ContactVcardTagger(
			cardDavBackend: $this->cardDav,
			runtime: new LinkSessionRuntime(userSession: $this->createMock(IUserSession::class), logger: $this->logger)
		);
	}

	private function link(?string $userId = null): ContactLink {
		$link = new ContactLink();
		$link->setAddressbookId(3);
		$link->setContactUri('jan.vcf');
		$link->setContactUid('u-1');
		if ($userId !== null) {
			$link->setUserId($userId);
		}
		return $link;
	}

	public function testTagAddsObjectAndRole(): void {
		$vcard = new VCard();
		$this->tagger->tag(vcard: $vcard, placement: new ContactPlacement(objectUuid: 'obj-9', registerId: 1, schemaId: null, role: 'owner'));

		$this->assertSame('obj-9', (string)$vcard->{'X-OPENREGISTER-OBJECT'});
		$this->assertSame('owner', (string)$vcard->{'X-OPENREGISTER-ROLE'});
	}

	public function testTagWithoutRoleAddsOnlyTheObject(): void {
		$vcard = new VCard();
		$this->tagger->tag(vcard: $vcard, placement: new ContactPlacement(objectUuid: 'obj-9', registerId: 1, schemaId: null, role: null));

		$this->assertSame('obj-9', (string)$vcard->{'X-OPENREGISTER-OBJECT'});
		$this->assertNull($vcard->{'X-OPENREGISTER-ROLE'});
	}

	public function testRetagRoleReplacesTheRoleOnTheCard(): void {
		$this->cardDav->method('getCard')->with(3, 'jan.vcf')->willReturn(['carddata' => self::CARD]);
		$written = null;
		$this->cardDav->expects($this->once())->method('updateCard')
			->willReturnCallback(function ($book, $uri, $data) use (&$written) {
				$written = $data;
				return 'etag';
			});

		$this->tagger->retagRole(link: $this->link(), role: 'new');

		$this->assertStringContainsString('X-OPENREGISTER-ROLE:new', $written);
		$this->assertStringNotContainsString('X-OPENREGISTER-ROLE:old', $written);
		$this->assertStringContainsString('X-OPENREGISTER-OBJECT:obj-1', $written);
	}

	public function testRetagRoleLeavesAUserLinkAlone(): void {
		$this->cardDav->expects($this->never())->method('getCard');
		$this->cardDav->expects($this->never())->method('updateCard');

		$this->tagger->retagRole(link: $this->link(userId: 'alice'), role: 'new');
	}

	public function testRetagRoleLogsAFailure(): void {
		$this->cardDav->method('getCard')->willThrowException(new Exception('gone'));
		$this->logger->expects($this->once())->method('warning')->with('Failed to update vCard role: gone');

		$this->tagger->retagRole(link: $this->link(), role: 'new');
	}

	public function testUntagLinkedCardRemovesBothProperties(): void {
		$this->cardDav->method('getCard')->willReturn(['carddata' => self::CARD]);
		$written = null;
		$this->cardDav->method('updateCard')->willReturnCallback(function ($book, $uri, $data) use (&$written) {
			$written = $data;
			return 'etag';
		});

		$this->tagger->untagLinkedCard(link: $this->link(), linkId: 7);

		$this->assertStringNotContainsString('X-OPENREGISTER-', $written);
		$this->assertStringContainsString('FN:Jan', $written);
	}

	public function testUntagLinkedCardSkipsAMissingCard(): void {
		$this->cardDav->method('getCard')->willReturn(false);
		$this->cardDav->expects($this->never())->method('updateCard');

		$this->tagger->untagLinkedCard(link: $this->link(), linkId: 7);
	}

	public function testUntagLinkedCardLogsWithContext(): void {
		$this->cardDav->method('getCard')->willThrowException(new \RuntimeException('broken'));
		$this->logger->expects($this->once())->method('warning')->with(
			'Failed to clean vCard properties (link row will still be removed): broken',
			['linkId' => 7, 'addressbookId' => 3, 'contactUri' => 'jan.vcf']
		);

		$this->tagger->untagLinkedCard(link: $this->link(), linkId: 7);
	}

	public function testCleanVcardOfSkipsAUserLink(): void {
		$this->cardDav->expects($this->never())->method('getCard');
		$this->logger->expects($this->once())->method('debug')->with('User link, no vCard to clean: u-1');

		$this->tagger->cleanVcardOf(link: $this->link(userId: 'alice'));
	}

	public function testCleanVcardOfRemovesTheProperties(): void {
		$this->cardDav->method('getCard')->willReturn(['carddata' => self::CARD]);
		$written = null;
		$this->cardDav->expects($this->once())->method('updateCard')
			->willReturnCallback(function ($book, $uri, $data) use (&$written) {
				$written = $data;
				return 'etag';
			});

		$this->tagger->cleanVcardOf(link: $this->link());

		$this->assertStringNotContainsString('X-OPENREGISTER-', $written);
	}

	public function testCleanVcardOfLogsAFailure(): void {
		$this->cardDav->method('getCard')->willThrowException(new Exception('down'));
		$this->logger->expects($this->once())->method('warning')->with('Failed to clean vCard for contact u-1: down');

		$this->tagger->cleanVcardOf(link: $this->link());
	}
}
