<?php

/**
 * ContactMenuRunTest — a contacts-menu pass carries the entry, the contact and its matches.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Contacts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Contacts;

use OCA\OpenRegister\Contacts\ContactMatches;
use OCA\OpenRegister\Contacts\ContactMenuRun;
use OCA\OpenRegister\Kernel\Contracts\ContactDetails;
use OCP\Contacts\ContactsMenu\IEntry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The run reads the primary email and full name from the contact it matched.
 */
#[CoversClass(ContactMenuRun::class)]
#[CoversClass(ContactMatches::class)]
#[UsesClass(ContactDetails::class)]
final class ContactMenuRunTest extends TestCase {

	/**
	 * The entry, matches, email and name reach the run as given.
	 *
	 * @return void
	 */
	public function testTheRunCarriesTheContactAndItsMatches(): void {
		$entry   = $this->createStub(IEntry::class);
		$contact = new ContactDetails(email: 'an@example.org', name: 'An de Vries', organization: 'Gemeente');
		$found   = new ContactMatches(contact: $contact, matches: [['uuid' => 'u-7']]);
		$run     = new ContactMenuRun(entry: $entry, found: $found);

		$this->assertSame($contact, $found->contact);
		$this->assertSame($entry, $run->entry);
		$this->assertSame([['uuid' => 'u-7']], $run->matches);
		$this->assertSame('an@example.org', $run->primaryEmail);
		$this->assertSame('An de Vries', $run->fullName);
	}//end testTheRunCarriesTheContactAndItsMatches()

	/**
	 * A contact without a name gives an empty full name, never null.
	 *
	 * @return void
	 */
	public function testAContactWithoutANameHasAnEmptyFullName(): void {
		$found = new ContactMatches(contact: new ContactDetails(email: ''), matches: []);
		$run   = new ContactMenuRun(entry: $this->createStub(IEntry::class), found: $found);

		$this->assertSame('', $run->fullName);
		$this->assertSame('', $run->primaryEmail);
		$this->assertSame([], $run->matches);
	}//end testAContactWithoutANameHasAnEmptyFullName()
}//end class
