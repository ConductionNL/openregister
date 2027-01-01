<?php

/**
 * JobKeyRequest: the broker record a job's one-use key is stored under.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Exchange;

use OCA\OpenRegister\Service\Exchange\BrokeredKeys;
use OCA\OpenRegister\Service\Exchange\JobKeyRequest;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Exchange\JobKeyRequest
 * @uses   \OCA\OpenRegister\Service\Exchange\BrokeredKeyRecord
 * @uses   \OCA\OpenRegister\AppInfo\ClassAliasMap
 */
final class JobKeyRequestTest extends TestCase {

	/**
	 * The record is a job key of the job's organisation, owned by whoever started it and named for the job.
	 *
	 * @return void
	 */
	public function testTheRecordIsAJobKeyNamedForTheJob(): void {
		$record = (new JobKeyRequest(jobName: 'export-42', uid: 'alice', organisation: 'org-1'))->record();

		$this->assertSame(BrokeredKeys::JOB_PROVIDER, $record->provider);
		$this->assertSame('Job key export-42', $record->name);
		$this->assertSame('org-1', $record->organisation);
		$this->assertSame('alice', $record->owner);
	}//end testTheRecordIsAJobKeyNamedForTheJob()

	/**
	 * The owner is the administrator, never the organisation, even when the two look alike.
	 *
	 * @return void
	 */
	public function testTheOwnerAndTheOrganisationAreNotSwapped(): void {
		$record = (new JobKeyRequest(jobName: 'load-7', uid: 'bob', organisation: 'org-2'))->record();

		$this->assertSame(['bob', 'org-2'], [$record->owner, $record->organisation]);
		$this->assertSame('Job key load-7', $record->name);
	}//end testTheOwnerAndTheOrganisationAreNotSwapped()
}//end class
