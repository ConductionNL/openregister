<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The act a federated recipient asks for carries its object and its verb unchanged.
 *
 * @spec openspec/specs/federation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Federation;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Federation\RecipientAct;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Service\Federation\RecipientAct::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
class RecipientActTest extends TestCase
{
    public function testAnActCarriesItsObjectAndVerb(): void
    {
        $object = new ObjectEntity();
        $object->setUuid('obj-1');

        $act = new RecipientAct(object: $object, verb: 'update');

        $this->assertSame($object, $act->object);
        $this->assertSame('update', $act->verb);
    }
}
