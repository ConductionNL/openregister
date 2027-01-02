<?php

/**
 * ContactLinkRows: building and filling contact link rows.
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

use OCA\OpenRegister\Db\ContactLink;
use OCA\OpenRegister\Service\ContactLinkRows;
use OCA\OpenRegister\Service\ContactPlacement;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ContactLinkRows.
 */
class ContactLinkRowsTest extends TestCase {

	private ContactLinkRows $rows;

	protected function setUp(): void {
		$this->rows = new ContactLinkRows();
	}

	public function testNewLinkCarriesObjectAndContact(): void {
		$link = $this->rows->newLink(objectUuid: 'obj-1', contactUid: 'u-1');

		$this->assertSame('obj-1', $link->getObjectUuid());
		$this->assertSame('u-1', $link->getContactUid());
		$this->assertNull($link->getId());
	}

	public function testPlaceSetsRegisterAndSchema(): void {
		$link = new ContactLink();
		$this->rows->place(link: $link, placement: new ContactPlacement(objectUuid: 'o', registerId: 2, schemaId: 5, role: null));

		$this->assertSame(2, $link->getRegisterId());
		$this->assertSame(5, $link->getSchemaId());
	}

	public function testPlaceWithoutSchemaKeepsTheSchema(): void {
		$link = new ContactLink();
		$link->setSchemaId(8);
		$this->rows->place(link: $link, placement: new ContactPlacement(objectUuid: 'o', registerId: 2, schemaId: null, role: null));

		$this->assertSame(8, $link->getSchemaId());
	}

	public function testStampLinkedBy(): void {
		$link = new ContactLink();
		$this->rows->stampLinkedBy(link: $link, uid: 'alice');

		$this->assertSame('alice', $link->getLinkedBy());
		$this->assertNotNull($link->getLinkedAt());
	}

	public function testApplyLinkFieldsCopiesEveryField(): void {
		$link = new ContactLink();
		$this->rows->applyLinkFields(link: $link, fields: [
			'addressbookId' => 3, 'contactUri' => 'jan.vcf', 'displayName' => 'Jan', 'email' => 'j@x.nl',
			'phone' => '06', 'org' => 'Acme', 'avatarUrl' => '/a.png',
		]);

		$this->assertSame(
			[3, 'jan.vcf', 'Jan', 'j@x.nl', '06', 'Acme', '/a.png'],
			[$link->getAddressbookId(), $link->getContactUri(), $link->getDisplayName(), $link->getEmail(), $link->getPhone(), $link->getOrg(), $link->getAvatarUrl()]
		);
	}

	public function testNewContactFieldsPrefersDisplayName(): void {
		$this->assertSame(
			['displayName' => 'Shown', 'email' => 'e', 'phone' => null, 'org' => null],
			$this->rows->newContactFields(data: ['displayName' => 'Shown', 'fullName' => 'Full', 'email' => 'e'])
		);
		$this->assertSame('Full', $this->rows->newContactFields(data: ['fullName' => 'Full'])['displayName']);
		$this->assertSame('Unknown', $this->rows->newContactFields(data: [])['displayName']);
	}

	public function testNewContactLinkBuildsTheRow(): void {
		$link = $this->rows->newContactLink(
			placement: new ContactPlacement(objectUuid: 'obj-1', registerId: 2, schemaId: 5, role: 'owner'),
			contact: ['uid' => 'AB CD', 'addressbookId' => 4, 'contactUri' => 'AB.vcf', 'displayName' => 'Jan', 'email' => null, 'phone' => '06', 'org' => null]
		);

		$this->assertSame('obj-1', $link->getObjectUuid());
		$this->assertSame(2, $link->getRegisterId());
		$this->assertSame(5, $link->getSchemaId());
		$this->assertSame('AB CD', $link->getContactUid());
		$this->assertSame(4, $link->getAddressbookId());
		$this->assertSame('owner', $link->getRole());
		$this->assertSame('/index.php/apps/contacts/photo/AB%20CD', $link->getAvatarUrl());
	}
}
