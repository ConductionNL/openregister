<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The pair a magic table resolves to keeps the exact register and schema it was built with.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Search\Service\RegisterSchemaPair;
use PHPUnit\Framework\TestCase;

final class RegisterSchemaPairTest extends TestCase
{
    public function testItKeepsTheRegisterAndSchemaInstancesItWasBuiltWith(): void
    {
        $register = new Register();
        $register->setSlug('zaken');
        $schema = new Schema();
        $schema->setSlug('zaak');

        $pair = new RegisterSchemaPair($register, $schema);

        self::assertSame($register, $pair->register);
        self::assertSame($schema, $pair->schema);
        self::assertSame('zaken', $pair->register->getSlug());
        self::assertSame('zaak', $pair->schema->getSlug());
    }

    public function testItsMembersCannotBeReplaced(): void
    {
        $pair = new RegisterSchemaPair(new Register(), new Schema());

        $this->expectException(\Error::class);
        $pair->register = new Register();
    }
}
