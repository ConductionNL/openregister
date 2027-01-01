<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectSource;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\ObjectSource\DbalRead;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A read carries its operation name and builds its statement only when asked.
 */
#[CoversClass(\OCA\OpenRegister\Service\ObjectSource\DbalRead::class)]
final class DbalReadTest extends TestCase
{
    public function testItCarriesTheOperationAndBuildsTheStatementOnlyWhenCalled(): void
    {
        $built = 0;
        $read  = new DbalRead(operation: 'findAll', statement: function () use (&$built): string {
            $built++;
            return 'SELECT 1';
        });

        $this->assertSame('findAll', $read->operation);
        $this->assertSame(0, $built);
        $this->assertSame('SELECT 1', ($read->statement)());
        $this->assertSame(1, $built);
    }
}
