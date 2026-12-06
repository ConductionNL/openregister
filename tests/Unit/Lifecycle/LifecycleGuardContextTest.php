<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * LifecycleGuardContext directly: the stored object's uuid as a string and
 * its data, an empty array when it has none.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Lifecycle;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Lifecycle\LifecycleGuardContext;
use PHPUnit\Framework\TestCase;

class LifecycleGuardContextTest extends TestCase
{
    public function testUuidAndStoredDataComeFromTheStoredObject(): void
    {
        $stored = new ObjectEntity();
        $stored->setUuid('0b6c3e0e-7c55-4f0a-9d0b-8d9b6b1f2a11');
        $stored->setObject(['status' => 'open']);

        $context = new LifecycleGuardContext(object: ['status' => 'closed'], stored: $stored, action: 'update', userId: 'ines');

        $this->assertSame('0b6c3e0e-7c55-4f0a-9d0b-8d9b6b1f2a11', $context->uuid());
        // The stored data is the entity's own object view, which carries the uuid as id.
        $this->assertSame($stored->getObject(), $context->storedData());
        $this->assertSame('open', $context->storedData()['status']);
        $this->assertSame(['status' => 'closed'], $context->object);
        $this->assertSame('update', $context->action);
        $this->assertSame('ines', $context->userId);
    }

    public function testNoUuidReadsAsEmptyString(): void
    {
        $context = new LifecycleGuardContext(object: [], stored: new ObjectEntity(), action: 'delete', userId: 'ines');

        $this->assertSame('', $context->uuid());
    }
}
