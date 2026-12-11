<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * PermissionCheck::setObject directly: an object brings its match envelope
 * and organisation; no object leaves both unset.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\PermissionCheck;
use PHPUnit\Framework\TestCase;

class PermissionCheckTest extends TestCase
{
    public function testObjectBringsItsEnvelopeAndOrganisation(): void
    {
        $object = new ObjectEntity();
        $object->setUuid('o-1');
        $object->setOrganisation('org-a');
        $object->setObject(['status' => 'open']);
        $check = new PermissionCheck(new Schema(), 'update');

        $check->setObject($object);

        $this->assertSame($object, $check->object);
        $this->assertSame('org-a', $check->objectOrganisation);
        $this->assertSame('open', $check->objectData['status']);
        $this->assertSame('org-a', $check->objectData['@self']['organisation']);
        $this->assertSame('update', $check->action);
    }

    public function testNoObjectLeavesDataAndOrganisationUnset(): void
    {
        $check = new PermissionCheck(new Schema(), 'read');

        $check->setObject(null);

        $this->assertNull($check->object);
        $this->assertNull($check->objectData);
        $this->assertNull($check->objectOrganisation);
        $this->assertSame([], $check->userGroups);
    }
}
