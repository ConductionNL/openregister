<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * DbalObjectRef::withId directly: a copy that names the object and keeps
 * the register, schema and configuration; the original is left untouched.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectSource;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\ObjectSource\DbalObjectRef;
use PHPUnit\Framework\TestCase;

class DbalObjectRefTest extends TestCase
{
    public function testWithIdCopiesEverythingButTheId(): void
    {
        $register = new Register();
        $schema   = new Schema();
        $ref      = new DbalObjectRef(register: $register, schema: $schema, config: ['table' => 'zaak']);

        $named = $ref->withId('42');

        $this->assertNotSame($ref, $named);
        $this->assertSame('42', $named->id);
        $this->assertSame($register, $named->register);
        $this->assertSame($schema, $named->schema);
        $this->assertSame(['table' => 'zaak'], $named->config);
        $this->assertNull($ref->id);
    }
}
