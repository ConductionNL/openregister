<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ReferencePointer::filters directly: one filter on the pointing field.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Calculation\ReferencePointer;
use PHPUnit\Framework\TestCase;

class ReferencePointerTest extends TestCase
{
    public function testFiltersOnTheFieldByTheUuid(): void
    {
        $pointer = new ReferencePointer(field: 'case', uuid: '5f1e8c1a-0000-4000-8000-000000000001');

        $this->assertSame(['case' => '5f1e8c1a-0000-4000-8000-000000000001'], $pointer->filters());
    }
}
