<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * appinfo/info.xml declares exactly one background job that runs the draft
 * expiry, and it is the job class that does it.
 *
 * @spec openspec/specs/form-destination/spec.md#scenario-the-job-is-registered
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppInfo;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\BackgroundJob\DraftExpiryJob;
use OCP\BackgroundJob\TimedJob;
use PHPUnit\Framework\TestCase;
use SimpleXMLElement;

class DraftExpiryJobRegisteredTest extends TestCase
{
    /**
     * THE JOB IS REGISTERED: one background job in info.xml runs the draft
     * expiry, the DraftExpiryJob, and it is a timed job.
     *
     * @return void
     *
     * @spec openspec/specs/form-destination/spec.md#scenario-the-job-is-registered
     */
    public function testInfoXmlDeclaresExactlyOneDraftExpiryJob(): void
    {
        $info = new SimpleXMLElement((string)file_get_contents(dirname(__DIR__, 3).'/appinfo/info.xml'));
        $jobs = array_map(
            static fn (SimpleXMLElement $job): string => ltrim(trim((string)$job), '\\'),
            $info->xpath('/info/background-jobs/job') ?: []
        );

        $draftJobs = array_values(array_filter($jobs, static fn (string $class): bool => stripos($class, 'Draft') !== false));

        $this->assertSame([DraftExpiryJob::class], $draftJobs);
        $this->assertTrue(is_subclass_of(DraftExpiryJob::class, TimedJob::class));
    }//end testInfoXmlDeclaresExactlyOneDraftExpiryJob()
}//end class
