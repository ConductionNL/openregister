<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\DAV\CardDAV\CardDavBackend;
use OCA\OpenRegister\Db\ContactLink;
use OCA\OpenRegister\Db\ContactLinkMapperInterface;
use OCA\OpenRegister\Service\ContactService;
use OCA\OpenRegister\Service\LinkSessionRuntime;
use OCP\IURLGenerator;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Sabre\VObject\Reader;

/**
 * ContactService::assignRole called directly: the link gets the role and is saved; a
 * contact card's single X-OPENREGISTER-ROLE is replaced; a user link has no card to retag;
 * a card that cannot be read is logged and the link is still saved.
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */
class ContactServiceAssignRoleDirectTest extends TestCase {

	private const CARD = "BEGIN:VCARD\r\nVERSION:3.0\r\nUID:sanne\r\nFN:Sanne de Vries\r\nX-OPENREGISTER-ROLE:applicant\r\nX-OPENREGISTER-ROLE:old\r\nEND:VCARD\r\n";

	private ?string $written = null;

	private function service(array|false|\Throwable $card, ?LoggerInterface $logger = null): ContactService {
		$mapper = $this->createMock(ContactLinkMapperInterface::class);
		$mapper->expects($this->once())->method('update')->willReturnArgument(0);
		$cardDav = $this->createMock(CardDavBackend::class);
		$get = $cardDav->method('getCard')->with(7, 'sanne.vcf');
		if ($card instanceof \Throwable) {
			$get->willThrowException($card);
		} else {
			$get->willReturn($card);
		}
		$cardDav->method('updateCard')->willReturnCallback(function ($book, $uri, $data): string {
			$this->assertSame([7, 'sanne.vcf'], [$book, $uri]);
			$this->written = $data;
			return 'etag';
		});
		return new ContactService(
			$mapper,
			$cardDav,
			new LinkSessionRuntime($this->createMock(IUserSession::class), $logger ?? $this->createMock(LoggerInterface::class)),
			$this->createMock(IURLGenerator::class)
		);
	}//end service()

	private static function link(?string $userId = null): ContactLink {
		$link = new ContactLink();
		$link->setAddressbookId(7);
		$link->setContactUri('sanne.vcf');
		$link->setRole('applicant');
		$link->setUserId($userId);
		return $link;
	}//end link()

	public function testTheCardsRoleIsReplacedAndTheLinkSaved(): void {
		$saved = $this->service(['carddata' => self::CARD])->assignRole(self::link(), 'witness');

		$this->assertSame('witness', $saved->getRole());
		$vcard = Reader::read((string)$this->written);
		$this->assertSame(['witness'], array_map('strval', iterator_to_array($vcard->select('X-OPENREGISTER-ROLE'), false)));
		$this->assertSame('Sanne de Vries', (string)$vcard->FN);
	}//end testTheCardsRoleIsReplacedAndTheLinkSaved()

	public function testAUserLinkHasNoCardToRetag(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');
		$saved = $this->service(['carddata' => self::CARD], $logger)->assignRole(self::link('sanne'), 'witness');

		$this->assertSame('witness', $saved->getRole());
		$this->assertNull($this->written);
	}//end testAUserLinkHasNoCardToRetag()

	public function testAMissingCardIsNotWritten(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');
		$this->service(false, $logger)->assignRole(self::link(), 'witness');
		$this->assertNull($this->written);
	}//end testAMissingCardIsNotWritten()

	public function testAnUnreadableCardIsLoggedAndTheLinkStillSaved(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('Failed to update vCard role: dav down');

		$saved = $this->service(new RuntimeException('dav down'), $logger)->assignRole(self::link(), 'witness');

		$this->assertSame('witness', $saved->getRole());
	}//end testAnUnreadableCardIsLoggedAndTheLinkStillSaved()
}//end class
