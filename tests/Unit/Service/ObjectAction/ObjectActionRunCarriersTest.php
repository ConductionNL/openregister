<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for the two object-action run carriers no test named: a
 * flow-body run keeps its target, definition and storable payload, and an
 * action listing keeps the object, schema and the actions available on it.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectAction;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\ObjectAction\ActionListingRun;
use OCA\OpenRegister\Service\ObjectAction\FlowBodyRun;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionDefinition;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionTarget;
use PHPUnit\Framework\TestCase;

class ObjectActionRunCarriersTest extends TestCase
{
    public function testAFlowBodyRunKeepsTargetDefinitionAndPayload(): void
    {
        $target     = new ObjectActionTarget(new ObjectEntity(), new Schema(), 'zaken', 'zaak');
        $definition = ObjectActionDefinition::fromDeclaration('hold', ['label' => 'Pauzeren']);
        $run        = new FlowBodyRun($target, $definition, ['reason' => 'wacht op stukken']);
        self::assertSame($target, $run->target);
        self::assertSame($definition, $run->definition);
        self::assertSame(['reason' => 'wacht op stukken'], $run->storable);
    }

    public function testAnActionListingKeepsWhatIsAvailable(): void
    {
        $object  = new ObjectEntity();
        $schema  = new Schema();
        $listing = new ActionListingRun($object, $schema, [['key' => 'hold', 'available' => true]]);
        self::assertSame([$object, $schema], [$listing->object, $listing->schema]);
        self::assertSame([['key' => 'hold', 'available' => true]], $listing->available);
    }
}
