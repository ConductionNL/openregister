<?php

/**
 * FormLinkScopeTest
 *
 * Where a form link points, and the unsaved row it builds.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\FormLinkScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\FormLinkScope::class)]
class FormLinkScopeTest extends TestCase
{
    public function testNewLinkCarriesTheScopeAndTheLinkingUserWithoutASchema(): void
    {
        $link = (new FormLinkScope(objectUuid: 'uuid-1', registerId: 7))->newLink('alice');

        $this->assertSame('uuid-1', $link->getObjectUuid());
        $this->assertSame(7, $link->getRegisterId());
        $this->assertNull($link->getSchemaId());
        $this->assertSame('alice', $link->getLinkedBy());
    }

    public function testInSchemaReturnsACopyAndLeavesTheOriginalWithoutASchema(): void
    {
        $scope  = new FormLinkScope(objectUuid: 'uuid-1', registerId: 7);
        $scoped = $scope->inSchema(42);

        $this->assertNotSame($scope, $scoped);
        $this->assertSame(42, $scoped->newLink('bob')->getSchemaId());
        $this->assertNull($scope->newLink('bob')->getSchemaId());
        $this->assertSame('uuid-1', $scoped->objectUuid);
        $this->assertSame(7, $scoped->registerId);
    }

    public function testInSchemaWithNullClearsAnEarlierSchema(): void
    {
        $cleared = (new FormLinkScope(objectUuid: 'u', registerId: 1))->inSchema(5)->inSchema(null);

        $this->assertNull($cleared->newLink('carol')->getSchemaId());
    }

    public function testEveryNewLinkIsAFreshRow(): void
    {
        $scope = new FormLinkScope(objectUuid: 'u', registerId: 1);

        $this->assertNotSame($scope->newLink('a'), $scope->newLink('a'));
        $this->assertSame('b', $scope->newLink('b')->getLinkedBy());
    }
}
