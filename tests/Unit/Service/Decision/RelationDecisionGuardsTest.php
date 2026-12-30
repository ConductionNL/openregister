<?php

/**
 * Unit tests for RelationDecisionGuards, the optional rules a relation decision is held to.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Decision
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Decision;

use OCA\OpenRegister\Kernel\Contracts\AlwaysMatchOverrideInterface;
use OCA\OpenRegister\Kernel\Contracts\CapacityPolicyReaderInterface;
use OCA\OpenRegister\Service\Decision\RelationDecisionGuards;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Decision\RelationDecisionGuards::class)]
class RelationDecisionGuardsTest extends TestCase
{

    public function testWithoutArgumentsNeitherGuardIsSet(): void
    {
        $guards = new RelationDecisionGuards();

        $this->assertNull($guards->fileSettings);
        $this->assertNull($guards->alwaysMatches);
    }

    public function testEachGuardIsKeptInItsOwnSlot(): void
    {
        $capacity = $this->createMock(CapacityPolicyReaderInterface::class);
        $release  = $this->createMock(AlwaysMatchOverrideInterface::class);

        $guards = new RelationDecisionGuards(fileSettings: $capacity, alwaysMatches: $release);

        $this->assertSame($capacity, $guards->fileSettings);
        $this->assertSame($release, $guards->alwaysMatches);
    }

    public function testOneGuardCanBeGivenWithoutTheOther(): void
    {
        $release = $this->createMock(AlwaysMatchOverrideInterface::class);

        $guards = new RelationDecisionGuards(alwaysMatches: $release);

        $this->assertNull($guards->fileSettings);
        $this->assertSame($release, $guards->alwaysMatches);
    }
}//end class
