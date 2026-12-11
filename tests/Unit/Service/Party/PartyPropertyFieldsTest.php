<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The property-naming fields of an `x-openregister-party` annotation,
 * directly: each must be a non-empty string naming a declared property.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Party;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Party\PartyPropertyFields;
use PHPUnit\Framework\TestCase;

class PartyPropertyFieldsTest extends TestCase
{
    public function testDeclaredNamesAndAbsentFieldsPass(): void
    {
        $fields = new PartyPropertyFields(['naam', 'adressen', 'ouder']);

        self::assertSame([], $fields->errors([]));
        self::assertSame([], $fields->errors(['nameProperty' => ' naam ', 'addressesProperty' => 'adressen', 'parentProperty' => 'ouder']));
    }

    public function testFieldsOtherThanTheFourAreNotChecked(): void
    {
        self::assertSame([], (new PartyPropertyFields(['naam']))->errors(['kind' => 42, 'labelProperty' => 'onbekend']));
    }

    public function testAnEmptyOrNonStringFieldIsRefused(): void
    {
        $errors = (new PartyPropertyFields(['naam']))->errors(['nameProperty' => '', 'indicatorsProperty' => ['naam']]);

        self::assertSame(
            [
                ['code' => 'party.field-not-string', 'message' => 'x-openregister-party "nameProperty" must be a non-empty string.'],
                ['code' => 'party.field-not-string', 'message' => 'x-openregister-party "indicatorsProperty" must be a non-empty string.'],
            ],
            $errors
        );
    }

    public function testAnUndeclaredPropertyIsRefusedByName(): void
    {
        $errors = (new PartyPropertyFields(['naam']))->errors(['nameProperty' => 'naam', 'parentProperty' => ' moeder ']);

        self::assertSame(
            [[
                'code'    => 'party.unknown-property',
                'message' => 'x-openregister-party "parentProperty" names "moeder", which is not a declared property of this schema.',
            ]],
            $errors
        );
    }

    public function testWithoutDeclaredPropertiesAnyNamePasses(): void
    {
        self::assertSame([], (new PartyPropertyFields([]))->errors(['nameProperty' => 'wat-dan-ook']));
    }
}
