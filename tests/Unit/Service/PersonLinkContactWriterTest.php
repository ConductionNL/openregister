<?php

/**
 * Tests for PersonLinkContactWriter, which links a person to an object as a user or as a contact card.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use Exception;
use OCA\OpenRegister\Db\ContactLink;
use OCA\OpenRegister\Service\ContactCardRef;
use OCA\OpenRegister\Service\ContactPlacement;
use OCA\OpenRegister\Service\ContactService;
use OCA\OpenRegister\Service\PersonLinkContactWriter;
use OCA\OpenRegister\Service\PersonLinkPlacement;
use OCA\OpenRegister\Service\PersonLinkTarget;
use OCA\OpenRegister\Service\PersonLinkTargets;
use OCA\OpenRegister\Service\UserLinkRequest;
use OCA\OpenRegister\Service\UserLinkWriter;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * A userId links a user; otherwise an addressbook card is linked; with neither the request is refused.
 */
final class PersonLinkContactWriterTest extends TestCase {

	/**
	 * The contact service.
	 *
	 * @var ContactService&MockObject
	 */
	private ContactService&MockObject $contacts;

	/**
	 * The user link writer.
	 *
	 * @var UserLinkWriter&MockObject
	 */
	private UserLinkWriter&MockObject $userLinks;

	/**
	 * The writer under test.
	 *
	 * @var PersonLinkContactWriter
	 */
	private PersonLinkContactWriter $writer;

	/**
	 * The placement every test links to: object obj-1 in register 4, schema 8, as "applicant".
	 *
	 * @var PersonLinkPlacement
	 */
	private PersonLinkPlacement $placement;

	/**
	 * A writer over mocked targets.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->contacts  = $this->createMock(originalClassName: ContactService::class);
		$this->userLinks = $this->createMock(originalClassName: UserLinkWriter::class);
		$this->writer    = new PersonLinkContactWriter(targets: new PersonLinkTargets(contacts: $this->contacts, userLinks: $this->userLinks));
		$this->placement = new PersonLinkPlacement(
			target: new PersonLinkTarget(objectUuid: 'obj-1', registerId: 4, schemaId: 8),
			role: 'applicant'
		);
	}//end setUp()

	/**
	 * A userId, trimmed, links that user to the object with the placement's role; no card is linked.
	 *
	 * @return void
	 */
	public function testUserIdLinksAUser(): void {
		$link = new ContactLink();
		$this->contacts->expects($this->never())->method('linkCard');
		$this->userLinks->expects($this->once())->method('write')->willReturnCallback(
			function (UserLinkRequest $request, ?string $role) use ($link): ContactLink {
				self::assertSame(expected: 'obj-1', actual: $request->objectUuid);
				self::assertSame(expected: 4, actual: $request->registerId);
				self::assertSame(expected: 8, actual: $request->schemaId);
				self::assertSame(expected: 'alice', actual: $request->userId);
				self::assertSame(expected: 'applicant', actual: $role);
				return $link;
			}
		);

		$result = $this->writer->write(placement: $this->placement, payload: ['userId' => '  alice ', 'addressbookId' => 2, 'contactUri' => 'c.vcf']);

		self::assertSame(expected: $link, actual: $result);
	}//end testUserIdLinksAUser()

	/**
	 * Without a userId the addressbook card is linked to the object with the placement's role.
	 *
	 * @return void
	 */
	public function testCardIsLinkedWithoutUserId(): void {
		$link = new ContactLink();
		$this->userLinks->expects($this->never())->method('write');
		$this->contacts->expects($this->once())->method('linkCard')->willReturnCallback(
			function (ContactCardRef $card, ContactPlacement $placement) use ($link): ContactLink {
				self::assertSame(expected: 2, actual: $card->addressbookId);
				self::assertSame(expected: 'person.vcf', actual: $card->contactUri);
				self::assertSame(expected: 'obj-1', actual: $placement->objectUuid);
				self::assertSame(expected: 4, actual: $placement->registerId);
				self::assertSame(expected: 8, actual: $placement->schemaId);
				self::assertSame(expected: 'applicant', actual: $placement->role);
				return $link;
			}
		);

		$result = $this->writer->write(placement: $this->placement, payload: ['userId' => ' ', 'addressbookId' => '2', 'contactUri' => ' person.vcf ']);

		self::assertSame(expected: $link, actual: $result);
	}//end testCardIsLinkedWithoutUserId()

	/**
	 * Without a userId, an addressbook id or a contact uri the request is refused with a 400.
	 *
	 * @return void
	 */
	public function testIncompletePayloadIsRefused(): void {
		$this->contacts->expects($this->never())->method('linkCard');
		$this->userLinks->expects($this->never())->method('write');

		foreach ([[], ['addressbookId' => 2], ['contactUri' => 'c.vcf'], ['addressbookId' => 0, 'contactUri' => 'c.vcf']] as $payload) {
			try {
				$this->writer->write(placement: $this->placement, payload: $payload);
				self::fail(message: 'An incomplete payload was accepted: '.json_encode($payload));
			} catch (Exception $e) {
				self::assertSame(expected: 400, actual: $e->getCode());
			}
		}
	}//end testIncompletePayloadIsRefused()
}//end class
