<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A resolved register and schema pair keeps the ids it was asked with and
 * the entities it resolved to.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Resolver;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Resolver\RegisterSchemaPair;
use PHPUnit\Framework\TestCase;

class RegisterSchemaPairTest extends TestCase
{
    public function testItKeepsTheAskedIdsAndTheResolvedEntities(): void
    {
        $register = new Register();
        $schema   = new Schema();

        $pair = new RegisterSchemaPair('zaken', 'zaak', $register, $schema);

        self::assertSame('zaken', $pair->getRegisterId());
        self::assertSame('zaak', $pair->getSchemaId());
        self::assertSame($register, $pair->getRegister());
        self::assertSame($schema, $pair->getSchema());
    }
}
