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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[\PHPUnit\Framework\Attributes\CoversClass(\OCA\OpenRegister\Service\Exchange\JobKeyRequest::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Exchange\BrokeredKeyRecord::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class JobKeyRequestTest extends TestCase {

	/**
	 * The record is a job key of the job's organisation, owned by whoever started it and named for the job.
	 *
	 * @return void
	 */
	public function testTheRecordIsAJobKeyNamedForTheJob(): void {
		$record = (new JobKeyRequest(jobName: 'export-42', uid: 'alice', organisation: 'org-1'))->record();

		$this->assertSame(expected: BrokeredKeys::JOB_PROVIDER, actual: $record->provider);
		$this->assertSame(expected: 'Job key export-42', actual: $record->name);
		$this->assertSame(expected: 'org-1', actual: $record->organisation);
		$this->assertSame(expected: 'alice', actual: $record->owner);
	}//end testTheRecordIsAJobKeyNamedForTheJob()

	/**
	 * The owner is the administrator, never the organisation, even when the two look alike.
	 *
	 * @return void
	 */
	public function testTheOwnerAndTheOrganisationAreNotSwapped(): void {
		$record = (new JobKeyRequest(jobName: 'load-7', uid: 'bob', organisation: 'org-2'))->record();

		$this->assertSame(expected: ['bob', 'org-2'], actual: [$record->owner, $record->organisation]);
		$this->assertSame(expected: 'Job key load-7', actual: $record->name);
	}//end testTheOwnerAndTheOrganisationAreNotSwapped()
}//end class
