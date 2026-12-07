<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * How a rule trace writes a value, directly: literals, scalars, JSON for the
 * rest, a marker for what cannot be encoded, and a cut at the limit.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rules;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Rules\RuleTrace;
use OCA\OpenRegister\Service\Rules\RuleTraceValue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RuleTraceValueTest extends TestCase
{
    /**
     * @return array<string, array{mixed, string}>
     */
    public static function values(): array
    {
        return [
            'true'       => [true, 'true'],
            'false'      => [false, 'false'],
            'null'       => [null, 'null'],
            'integer'    => [42, '42'],
            'float'      => [1.5, '1.5'],
            'text'       => ['open', 'open'],
            'empty text' => ['', ''],
            'list'       => [[1, 'a'], '[1,"a"]'],
            'map'        => [['status' => 'open'], '{"status":"open"}'],
            'bad UTF-8'  => [["\xB1\x31"], 'unrenderable'],
        ];
    }

    #[DataProvider('values')]
    public function testItRendersEachKindOfValue(mixed $value, string $expected): void
    {
        self::assertSame($expected, (new RuleTraceValue())->render($value));
    }

    public function testAValueAtTheLimitIsKept(): void
    {
        $value = str_repeat('é', RuleTrace::VALUE_LIMIT);

        self::assertSame($value, (new RuleTraceValue())->render($value));
    }

    public function testALongerValueIsCutByCharactersWithAnEllipsis(): void
    {
        $rendered = (new RuleTraceValue())->render(str_repeat('é', RuleTrace::VALUE_LIMIT + 1));

        self::assertSame(str_repeat('é', RuleTrace::VALUE_LIMIT).'…', $rendered);
        self::assertSame(RuleTrace::VALUE_LIMIT + 1, mb_strlen($rendered));
    }
}
