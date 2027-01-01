<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * RegisterSchemaFilter::matches directly: a null side matches anything, a
 * set side matches only its own id.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper\RegisterSchemaFilter;
use PHPUnit\Framework\TestCase;

class RegisterSchemaFilterTest extends TestCase
{
    public function testNoFilterMatchesEveryPair(): void
    {
        $this->assertTrue((new RegisterSchemaFilter(registerId: null, schemaId: null))->matches([1, 2]));
    }

    public function testRegisterOnly(): void
    {
        $filter = new RegisterSchemaFilter(registerId: 6, schemaId: null);

        $this->assertTrue($filter->matches([6, 99]));
        $this->assertFalse($filter->matches([7, 99]));
    }

    public function testSchemaOnly(): void
    {
        $filter = new RegisterSchemaFilter(registerId: null, schemaId: 12);

        $this->assertTrue($filter->matches([1, 12]));
        $this->assertFalse($filter->matches([1, 13]));
    }

    public function testBothMustMatch(): void
    {
        $filter = new RegisterSchemaFilter(registerId: 6, schemaId: 12);

        $this->assertTrue($filter->matches([6, 12]));
        $this->assertFalse($filter->matches([6, 13]));
        $this->assertFalse($filter->matches([7, 12]));
    }
}
