<?php

/**
 * Tests for the vCard text of a contact created from an object.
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

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\ContactPlacement;
use OCA\OpenRegister\Service\NewContactCard;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(NewContactCard::class)]
#[UsesClass(ContactPlacement::class)]
final class NewContactCardTest extends TestCase {

	public function testAFullCardCarriesEveryFieldAndItsObjectAndRole(): void {
		$text = (new NewContactCard())->text(
			placement: new ContactPlacement(objectUuid: 'obj-1', registerId: 1, schemaId: null, role: 'applicant'),
			contact: ['uid' => 'u-1', 'displayName' => 'Ann Smit', 'email' => 'ann@example.org', 'phone' => '0612345678', 'org' => 'Acme']
		);

		self::assertSame(
			"BEGIN:VCARD\r\nVERSION:3.0\r\nUID:u-1\r\nFN:Ann Smit\r\nEMAIL;TYPE=INTERNET:ann@example.org\r\n"
			."TEL;TYPE=CELL:0612345678\r\nORG:Acme\r\nX-OPENREGISTER-OBJECT:obj-1\r\nX-OPENREGISTER-ROLE:applicant\r\nEND:VCARD\r\n",
			$text
		);
	}//end testAFullCardCarriesEveryFieldAndItsObjectAndRole()

	public function testEmptyFieldsAndANullRoleAreLeftOut(): void {
		$text = (new NewContactCard())->text(
			placement: new ContactPlacement(objectUuid: 'obj-2', registerId: 1, schemaId: 2, role: null),
			contact: ['uid' => 'u-2', 'displayName' => 'Bob', 'email' => '', 'phone' => null, 'org' => null]
		);

		self::assertSame(
			"BEGIN:VCARD\r\nVERSION:3.0\r\nUID:u-2\r\nFN:Bob\r\nX-OPENREGISTER-OBJECT:obj-2\r\nEND:VCARD\r\n",
			$text
		);
	}//end testEmptyFieldsAndANullRoleAreLeftOut()
}//end class
