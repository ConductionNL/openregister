<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ObjectNameSource builds the "<registerId>:<schemaId>" name source, and CacheHandler's
 * objectNameSource still answers the same.
 *
 * @spec openspec/specs/schema-driven-read-coercion/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Object\CacheHandler;
use OCA\OpenRegister\Service\Object\ObjectNameSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ObjectNameSource::class)]
class ObjectNameSourceTest extends TestCase
{
    public function testJoinsRegisterAndSchemaIds(): void
    {
        $this->assertSame('4:9', ObjectNameSource::of(register: 4, schema: 9));
    }

    public function testNumericStringsAreReadAsIntegers(): void
    {
        $this->assertSame('1:12', ObjectNameSource::of(register: '01', schema: '12'));
    }

    /**
     * @return array<string, array{0: mixed, 1: mixed}>
     */
    public static function missingIds(): array
    {
        return [
            'no register' => [null, 2],
            'no schema'   => [3, null],
            'text schema' => [3, 'person'],
            'empty'       => ['', ''],
        ];
    }

    #[DataProvider('missingIds')]
    public function testAnIdThatIsMissingOrNotNumericHasNoSource(mixed $register, mixed $schema): void
    {
        $this->assertNull(ObjectNameSource::of(register: $register, schema: $schema));
    }

    public function testCacheHandlerAnswersTheSameAsTheSourceClass(): void
    {
        $this->assertSame('7:8', CacheHandler::objectNameSource(register: 7, schema: '8'));
        $this->assertNull(CacheHandler::objectNameSource(register: null, schema: 8));
    }
}
