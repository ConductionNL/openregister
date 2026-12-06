<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * MigrationSide directly: loaded only once both its register and its schema
 * entity are resolved.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Object\MigrationSide;
use PHPUnit\Framework\TestCase;

class MigrationSideTest extends TestCase
{
    public function testLoadedOnlyWithBothEntities(): void
    {
        $side = new MigrationSide(register: 'zaken', schema: 7);
        $this->assertFalse($side->isLoaded());

        $side->registerEntity = new \stdClass();
        $this->assertFalse($side->isLoaded());

        $side->registerEntity = null;
        $side->schemaEntity   = new \stdClass();
        $this->assertFalse($side->isLoaded());

        $side->registerEntity = new \stdClass();
        $this->assertTrue($side->isLoaded());
        $this->assertSame('zaken', $side->register);
        $this->assertSame(7, $side->schema);
    }
}
