<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The register and schema a uniqueness hint looks in, and the lookup it
 * builds for one property value inside them.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Quality;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Quality\UniqueHintLookup;
use OCA\OpenRegister\Service\Quality\UniqueHintScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(UniqueHintScope::class)]
#[UsesClass(UniqueHintLookup::class)]
final class UniqueHintScopeTest extends TestCase
{
    public function testALookupCarriesThePropertyAndValueInsideTheScope(): void
    {
        $scope = new UniqueHintScope(register: 'cases', schema: 7);

        $lookup = $scope->lookup('email', 'ines@example.org');

        $this->assertSame('email', $lookup->property);
        $this->assertSame('ines@example.org', $lookup->value);
        $this->assertSame('cases', $lookup->register);
        $this->assertSame(7, $lookup->schema);
    }

    public function testEachLookupIsItsOwnAndLeavesTheScopeAsItWas(): void
    {
        $scope = new UniqueHintScope(register: null, schema: null);

        $first  = $scope->lookup('code', 'A1');
        $second = $scope->lookup('code', ['nested' => true]);

        $this->assertNotSame($first, $second);
        $this->assertSame('A1', $first->value);
        $this->assertSame(['nested' => true], $second->value);
        $this->assertNull($second->register);
        $this->assertNull($second->schema);
        $this->assertNull($scope->register);
        $this->assertNull($scope->schema);
    }
}
