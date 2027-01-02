<?php

/**
 * ContactAddressbooks: the session user's addressbooks and the links they may see.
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
use OCA\OpenRegister\Service\ContactAddressbooks;
use OCA\OpenRegister\Service\LinkSessionRuntime;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for ContactAddressbooks.
 */
class ContactAddressbooksTest extends TestCase {

	/**
	 * @var CardDavBackend&MockObject
	 */
	private CardDavBackend&MockObject $cardDav;

	private function books(bool $loggedIn): ContactAddressbooks {
		$this->cardDav = $this->createMock(CardDavBackend::class);
		$session = $this->createMock(IUserSession::class);
		$user = null;
		if ($loggedIn === true) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn('alice');
		}
		$session->method('getUser')->willReturn($user);
		return new ContactAddressbooks(
			cardDavBackend: $this->cardDav,
			runtime: new LinkSessionRuntime(userSession: $session, logger: $this->createMock(LoggerInterface::class))
		);
	}

	public function testIdsOfTheUsersAddressbooks(): void {
		$books = $this->books(loggedIn: true);
		$this->cardDav->method('getAddressBooksForUser')->with('principals/users/alice')
			->willReturn([['id' => '4'], ['id' => 9]]);

		$this->assertSame([4, 9], $books->currentUserAddressbookIds());
	}

	public function testNoIdsWhenAnonymous(): void {
		$books = $this->books(loggedIn: false);
		$this->cardDav->expects($this->never())->method('getAddressBooksForUser');

		$this->assertSame([], $books->currentUserAddressbookIds());
	}

	public function testRequireReturnsTheFirstAddressbook(): void {
		$books = $this->books(loggedIn: true);
		$this->cardDav->method('getAddressBooksForUser')->willReturn([['id' => 4], ['id' => 9]]);

		$this->assertSame(['id' => 4], $books->requireUserAddressbook());
	}

	public function testRequireThrowsWithoutAddressbook(): void {
		$books = $this->books(loggedIn: true);
		$this->cardDav->method('getAddressBooksForUser')->willReturn([]);

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('No addressbook found');
		$books->requireUserAddressbook();
	}

	public function testRequireThrowsWhenAnonymous(): void {
		$books = $this->books(loggedIn: false);

		$this->expectExceptionMessage('No addressbook found');
		$books->requireUserAddressbook();
	}

	public function testVisibleRowsKeepUserLinksAndOwnAddressbooks(): void {
		$own = new ContactLink();
		$own->setAddressbookId(4);
		$own->setContactUid('own');
		$other = new ContactLink();
		$other->setAddressbookId(5);
		$other->setContactUid('other');
		$user = new ContactLink();
		$user->setUserId('bob');
		$user->setContactUid('user');

		$rows = ContactAddressbooks::visibleLinkRows(links: [$own, $other, $user], allowedBookIds: [4]);

		$this->assertSame(['own', 'user'], array_column($rows, 'contactUid'));
		$this->assertSame([0, 1], array_keys($rows));
	}
}
