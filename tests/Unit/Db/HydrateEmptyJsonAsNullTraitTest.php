<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * HydrateEmptyJsonAsNullTrait::hydrate on a real BulkJob: admitted fields are set
 * through their setters, an empty JSON field becomes null, and the trait's own
 * private helper is never reachable as a field (a body key `hydrated` or
 * `applyHydratedField` is skipped, not called).
 *
 * @spec exclude shared entity plumbing, not a capability of its own
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\BulkJob;
use PHPUnit\Framework\TestCase;

class HydrateEmptyJsonAsNullTraitTest extends TestCase
{
    public function testAdmittedFieldsAreSetAndAnEmptyJsonFieldBecomesNull(): void
    {
        $job = new BulkJob();
        $job->setParameters(['old' => true]);

        $job->hydrate(['action' => 'delete', 'parameters' => [], 'registerId' => 7]);

        $this->assertSame('delete', $job->getAction());
        $this->assertNull($job->getParameters());
        $this->assertSame(7, $job->getRegisterId());
    }

    public function testTheTraitsOwnHelperIsNotAFieldABodyCanReach(): void
    {
        $job = new BulkJob();

        $job->hydrate(['hydrated' => 'x', 'applyHydratedField' => 'y', 'action' => 'delete']);

        $this->assertSame('delete', $job->getAction());
        $this->assertArrayNotHasKey('hydrated', $job->getUpdatedFields());
        $this->assertArrayNotHasKey('applyHydratedField', $job->getUpdatedFields());
    }
}
