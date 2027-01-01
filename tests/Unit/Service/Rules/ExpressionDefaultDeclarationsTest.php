<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Checking declared expression defaults on schema properties, directly: a
 * malformed expression and an expression beside a literal default are
 * reported per property, everything else passes.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rules;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Rules\ExpressionDefaultDeclarations;
use OCA\OpenRegister\Service\Rules\ExpressionDefaultResolver;
use PHPUnit\Framework\TestCase;

class ExpressionDefaultDeclarationsTest extends TestCase
{
    private const KEY = ExpressionDefaultResolver::ANNOTATION;

    private const GOOD = ['dateAdd' => [['prop' => 'ontvangstdatum'], 42, 'days']];

    private function codes(array $properties): array
    {
        return array_column((new ExpressionDefaultDeclarations())->errors($properties), 'code');
    }

    public function testPropertiesWithoutAnExpressionPass(): void
    {
        self::assertSame([], $this->codes(['a' => ['type' => 'string', 'default' => 'x'], 'b' => 'not a property']));
    }

    public function testAWellFormedExpressionPassesAlsoBesideANullDefault(): void
    {
        self::assertSame([], $this->codes([
            'deadline' => [self::KEY => self::GOOD],
            'other'    => [self::KEY => self::GOOD, 'default' => null],
        ]));
    }

    public function testMalformedExpressionsAreReported(): void
    {
        self::assertSame(
            array_fill(0, 4, ExpressionDefaultResolver::CODE_MALFORMED),
            $this->codes([
                'a' => [self::KEY => 'dateAdd(ontvangstdatum, 42)'],
                'b' => [self::KEY => []],
                'c' => [self::KEY => ['dateAdd' => [], 'extra' => 1]],
                'd' => [self::KEY => null],
            ])
        );
    }

    public function testAnExpressionBesideALiteralDefaultIsReported(): void
    {
        $errors = (new ExpressionDefaultDeclarations())->errors(['deadline' => [self::KEY => self::GOOD, 'default' => '2026-01-01']]);

        self::assertSame(ExpressionDefaultResolver::CODE_TWO_DEFAULTS, $errors[0]['code']);
        self::assertStringContainsString('Property "deadline" declares both a literal "default"', $errors[0]['message']);
    }

    public function testTheMessageNamesThePropertyAndTheAnnotation(): void
    {
        $errors = (new ExpressionDefaultDeclarations())->errors(['termijn' => [self::KEY => 'x']]);

        self::assertStringContainsString('Property "termijn": '.self::KEY.' must be a JSON-AST expression', $errors[0]['message']);
    }
}
