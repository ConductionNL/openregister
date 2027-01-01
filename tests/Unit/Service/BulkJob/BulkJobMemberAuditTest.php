<?php

/**
 * Unit tests for BulkJobMemberAudit.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\BulkJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/bulk-action-jobs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\BulkJob;

use OCA\OpenRegister\Db\BulkJob;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\BulkJob\BulkJobMemberAudit;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Each member a job wrote gets a `bulk.applied` entry naming the job, its action and its reason.
 */
#[CoversClass(BulkJobMemberAudit::class)]
final class BulkJobMemberAuditTest extends TestCase {

	/**
	 * The entry carries the job, the action, the justification and the starter as actor.
	 *
	 * @return void
	 */
	public function testTheEntryNamesTheJobAndItsStarter(): void {
		$job = new BulkJob();
		$job->setUuid('job-1');
		$job->setAction('set-status');
		$job->setJustification('yearly clean-up');
		$job->setStartedBy('alice');
		$object = new ObjectEntity();

		$entry = (new BulkJobMemberAudit())->entry(job: $job, object: $object);

		self::assertSame($object, $entry->object);
		self::assertSame('bulk.applied', $entry->action);
		self::assertSame(['bulkJob' => 'job-1', 'bulkAction' => 'set-status', 'reason' => 'yearly clean-up'], $entry->context);
		self::assertSame('alice', $entry->actorId);
	}//end testTheEntryNamesTheJobAndItsStarter()
}//end class
