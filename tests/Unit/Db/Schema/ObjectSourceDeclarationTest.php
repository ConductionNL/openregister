<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ObjectSourceDeclaration::declared directly: an object-source block that
 * names a provider is returned as is, one that does not is no source, and a
 * schema without one but with a view reference reads from that view, read-only.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\Schema;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Schema\ObjectSourceDeclaration;
use PHPUnit\Framework\TestCase;

class ObjectSourceDeclarationTest extends TestCase
{
    public function testDeclaredSourceWithAProviderIsReturnedAsIs(): void
    {
        $source = ['provider' => 'dbal', 'config' => ['table' => 'zaak']];

        $this->assertSame($source, (new ObjectSourceDeclaration())->declared(['x-openregister-object-source' => $source]));
    }

    public function testSourceWithoutAProviderIsNoSource(): void
    {
        $declaration = new ObjectSourceDeclaration();

        $this->assertNull($declaration->declared(['x-openregister-object-source' => ['config' => []]]));
        $this->assertNull($declaration->declared(['x-openregister-object-source' => ['provider' => '']]));
        $this->assertNull($declaration->declared(['x-openregister-object-source' => ['provider' => 5]]));
    }

    public function testDeclaredSourceWinsOverAViewWithoutAProviderToo(): void
    {
        $configuration = ['x-openregister-object-source' => ['provider' => ''], 'x-openregister-view' => ['view' => 'open-zaken']];

        $this->assertNull((new ObjectSourceDeclaration())->declared($configuration));
    }

    public function testViewReferenceBecomesAReadOnlyViewSource(): void
    {
        $declaration = new ObjectSourceDeclaration();

        $this->assertSame(
            ['provider' => 'view', 'config' => ['view' => 'open-zaken'], 'readOnly' => true],
            $declaration->declared(['x-openregister-view' => ['view' => 'open-zaken']])
        );
        $this->assertSame(
            ['provider' => 'view', 'config' => ['view' => 12], 'readOnly' => true],
            $declaration->declared(['x-openregister-object-source' => 'not a block', 'x-openregister-view' => ['view' => 12]])
        );
    }

    public function testNoSourceAndNoUsableViewIsNull(): void
    {
        $declaration = new ObjectSourceDeclaration();

        $this->assertNull($declaration->declared(null));
        $this->assertNull($declaration->declared([]));
        $this->assertNull($declaration->declared(['x-openregister-view' => ['view' => '']]));
        $this->assertNull($declaration->declared(['x-openregister-view' => ['view' => 1.5]]));
    }
}
