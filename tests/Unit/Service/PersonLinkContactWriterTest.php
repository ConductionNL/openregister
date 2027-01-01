<?php

/**
 * PersonLinkContactWriter unit tests
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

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
 * A person link goes to a user account when the payload names one, and to an address-book card otherwise.
 *
 * @spec openspec/specs/people-on-objects/spec.md
 */
class PersonLinkContactWriterTest extends TestCase {

	/**
	 * @var ContactService&MockObject
	 */
	private $contacts;

	/**
	 * @var UserLinkWriter&MockObject
	 */
	private $userLinks;

	/**
	 * The writer under test.
	 *
	 * @var PersonLinkContactWriter
	 */
	private PersonLinkContactWriter $writer;

	/**
	 * Where the person is linked: object u-1 in register 4, schema 7, as a witness.
	 *
	 * @var PersonLinkPlacement
	 */
	private PersonLinkPlacement $placement;

	/**
	 * Fresh mocks for every test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->contacts  = $this->createMock(ContactService::class);
		$this->userLinks = $this->createMock(UserLinkWriter::class);
		$this->writer    = new PersonLinkContactWriter(new PersonLinkTargets($this->contacts, $this->userLinks));
		$this->placement = new PersonLinkPlacement(new PersonLinkTarget('u-1', 4, 7), 'witness');
	}//end setUp()

	/**
	 * A payload with a user id links that account, trimmed, on the placement's object and role.
	 *
	 * @return void
	 */
	public function testAUserIdLinksTheAccount(): void {
		$link = new ContactLink();
		$this->contacts->expects($this->never())->method('linkCard');
		$this->userLinks->expects($this->once())->method('write')
			->with(
				$this->callback(static fn (UserLinkRequest $r): bool => [$r->objectUuid, $r->registerId, $r->schemaId, $r->userId] === ['u-1', 4, 7, 'alice']),
				'witness'
			)
			->willReturn($link);

		$this->assertSame($link, $this->writer->write($this->placement, ['userId' => '  alice ', 'addressbookId' => 3, 'contactUri' => 'c.vcf']));
	}//end testAUserIdLinksTheAccount()

	/**
	 * Without a user id, the address book and contact uri link the card on the same placement.
	 *
	 * @return void
	 */
	public function testAnAddressBookCardIsLinkedWithoutAUserId(): void {
		$link = new ContactLink();
		$this->userLinks->expects($this->never())->method('write');
		$this->contacts->expects($this->once())->method('linkCard')
			->with(
				$this->callback(static fn (ContactCardRef $c): bool => [$c->addressbookId, $c->contactUri] === [3, 'c.vcf']),
				$this->callback(static fn (ContactPlacement $p): bool => [$p->objectUuid, $p->registerId, $p->schemaId, $p->role] === ['u-1', 4, 7, 'witness'])
			)
			->willReturn($link);

		$this->assertSame($link, $this->writer->write($this->placement, ['userId' => '  ', 'addressbookId' => '3', 'contactUri' => ' c.vcf ']));
	}//end testAnAddressBookCardIsLinkedWithoutAUserId()

	/**
	 * Neither a user id nor a whole card reference is refused with 400.
	 *
	 * @return void
	 */
	public function testNeitherAUserNorACardIsRefused(): void {
		$this->contacts->expects($this->never())->method('linkCard');
		$this->userLinks->expects($this->never())->method('write');

		foreach ([[], ['addressbookId' => 3], ['contactUri' => 'c.vcf'], ['addressbookId' => 0, 'contactUri' => 'c.vcf'], ['addressbookId' => 3, 'contactUri' => ' ']] as $payload) {
			try {
				$this->writer->write($this->placement, $payload);
				$this->fail('A payload without a user or a card must be refused');
			} catch (Exception $e) {
				$this->assertSame('Either userId or addressbookId+contactUri is required', $e->getMessage());
				$this->assertSame(400, $e->getCode());
			}
		}
	}//end testNeitherAUserNorACardIsRefused()
}//end class
