<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ExampleSetDateValue::moment directly: a parseable date string becomes a
 * DateTime, anything blank, unparseable or not a string is null.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetDateValue;
use PHPUnit\Framework\TestCase;

class ExampleSetDateValueTest extends TestCase
{
    public function testParseableStringBecomesADateTime(): void
    {
        $moment = ExampleSetDateValue::moment('2026-12-06T10:00:00+00:00');

        $this->assertInstanceOf(DateTime::class, $moment);
        $this->assertSame('2026-12-06T10:00:00+00:00', $moment->format('c'));
    }

    public function testRelativeExpressionsParse(): void
    {
        $this->assertInstanceOf(DateTime::class, ExampleSetDateValue::moment('-3 days'));
    }

    public function testBlankUnparseableOrNonStringIsNull(): void
    {
        foreach (['', '   ', 'geen datum', null, 1_700_000_000, ['2026-01-01']] as $value) {
            $this->assertNull(ExampleSetDateValue::moment($value), var_export($value, true));
        }
    }
}
