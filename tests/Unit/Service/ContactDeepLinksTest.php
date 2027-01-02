<?php

/**
 * ContactDeepLinks: the Contacts-app link of a listed contact link.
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

use OCA\DAV\CardDAV\CardDavBackend;
use OCA\OpenRegister\Db\ContactLink;
use OCA\OpenRegister\Service\ContactDeepLinks;
use OCA\OpenRegister\Service\LinkSessionRuntime;
use OCP\IURLGenerator;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for ContactDeepLinks.
 */
class ContactDeepLinksTest extends TestCase {

	/**
	 * @var CardDavBackend&MockObject
	 */
	private CardDavBackend&MockObject $cardDav;

	private ContactDeepLinks $links;

	protected function setUp(): void {
		$this->cardDav = $this->createMock(CardDavBackend::class);
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('linkToRoute')->with('contacts.page.index')->willReturn('/index.php/apps/contacts/');
		$this->links = new ContactDeepLinks(
			cardDavBackend: $this->cardDav,
			urlGenerator: $urls,
			runtime: new LinkSessionRuntime(userSession: $this->createMock(IUserSession::class), logger: $this->createMock(LoggerInterface::class))
		);
	}

	private function link(?int $book, string $uid): ContactLink {
		$link = new ContactLink();
		if ($book !== null) {
			$link->setAddressbookId($book);
		}
		$link->setContactUid($uid);
		return $link;
	}

	public function testAddsTheEncodedContactUrl(): void {
		$this->cardDav->method('getAddressBookById')->with(3)->willReturn(['uri' => 'contacts']);

		$row = $this->links->withDeepLink(link: $this->link(3, 'u-1'), row: ['id' => 1]);

		$token = rawurlencode(base64_encode('u-1~contacts'));
		$this->assertSame(['id' => 1, 'url' => '/index.php/apps/contacts/All%20contacts/' . $token], $row);
	}

	public function testLeavesTheRowWhenTheAddressbookIsGone(): void {
		$this->cardDav->method('getAddressBookById')->willReturn(null);

		$this->assertSame(['id' => 1], $this->links->withDeepLink(link: $this->link(3, 'u-1'), row: ['id' => 1]));
	}

	public function testLeavesTheRowWhenTheAddressbookHasNoUri(): void {
		$this->cardDav->method('getAddressBookById')->willReturn(['uri' => '']);

		$this->assertSame(['id' => 1], $this->links->withDeepLink(link: $this->link(3, 'u-1'), row: ['id' => 1]));
	}

	public function testLeavesTheRowWithoutUidOrAddressbook(): void {
		$this->cardDav->expects($this->never())->method('getAddressBookById');

		$this->assertSame(['id' => 1], $this->links->withDeepLink(link: $this->link(3, ''), row: ['id' => 1]));
		$this->assertSame(['id' => 1], $this->links->withDeepLink(link: $this->link(null, 'u-1'), row: ['id' => 1]));
	}

	public function testLeavesTheRowWhenCardDavThrows(): void {
		$this->cardDav->method('getAddressBookById')->willThrowException(new \RuntimeException('down'));

		$this->assertSame(['id' => 1], $this->links->withDeepLink(link: $this->link(3, 'u-1'), row: ['id' => 1]));
	}
}
