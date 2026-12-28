<?php

/**
 * JobKeyCredential: the job key a job reads back and the organisation it runs for.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Exchange;

use OCA\OpenRegister\Service\Exchange\JobKeyCredential;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Exchange\JobKeyCredential
 */
final class JobKeyCredentialTest extends TestCase {

	/**
	 * The credential id and the organisation are kept apart, as given.
	 *
	 * @return void
	 */
	public function testItCarriesTheCredentialAndTheOrganisationAsGiven(): void {
		$credential = new JobKeyCredential(credentialId: 'cred-1', organisation: 'org-1');

		$this->assertSame('cred-1', $credential->credentialId);
		$this->assertSame('org-1', $credential->organisation);
	}//end testItCarriesTheCredentialAndTheOrganisationAsGiven()

	/**
	 * Its fields cannot be changed after construction, so a job cannot point it at another key.
	 *
	 * @return void
	 */
	public function testItCannotBeChangedAfterConstruction(): void {
		$credential = new JobKeyCredential(credentialId: 'cred-1', organisation: 'org-1');

		$this->expectException(\Error::class);
		$credential->credentialId = 'cred-2';
	}//end testItCannotBeChangedAfterConstruction()
}//end class
