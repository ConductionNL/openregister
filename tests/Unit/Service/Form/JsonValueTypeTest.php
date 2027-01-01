<?php

/**
 * The JSON type of a form's fixed value.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Form
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/form-destination/spec.md#requirement-openregister-must-judge-a-forms-mapping-against-its-destination-schema
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <dev@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Form;

use OCA\OpenRegister\Service\Form\JsonValueType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * Every PHP value maps to the JSON type a schema would name.
 */
#[CoversClass(JsonValueType::class)]
final class JsonValueTypeTest extends TestCase
{
    /**
     * Values and their JSON types.
     *
     * @return array<string, array{mixed, string}>
     */
    public static function values(): array
    {
        return [
            'null'        => [null, 'null'],
            'boolean'     => [false, 'boolean'],
            'integer'     => [7, 'integer'],
            'number'      => [1.5, 'number'],
            'string'      => ['x', 'string'],
            'list'        => [[1, 2], 'array'],
            'empty list'  => [[], 'array'],
            'map'         => [['a' => 1], 'object'],
            'php object'  => [new stdClass(), 'object'],
        ];
    }//end values()

    /**
     * Each value gets its JSON type.
     *
     * @param mixed  $value    The value.
     * @param string $expected The JSON type.
     *
     * @return void
     */
    #[DataProvider('values')]
    public function testEachValueGetsItsJsonType(mixed $value, string $expected): void
    {
        self::assertSame($expected, (new JsonValueType())->of(value: $value));
    }//end testEachValueGetsItsJsonType()
}//end class
