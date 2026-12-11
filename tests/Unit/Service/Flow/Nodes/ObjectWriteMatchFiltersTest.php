<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ObjectWriteMatchFilters directly: the register and schema always filter,
 * a declared property filters by name, an undeclared metadata name or an
 * @self. name filters under @self, and an unknown name is refused unless the
 * schema declares no properties at all.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteMatchFilters;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWritePlan;
use OCP\IL10N;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class ObjectWriteMatchFiltersTest extends TestCase
{
    /**
     * @param array<string, mixed> $properties The schema's properties.
     *
     * @return ObjectWriteMatchFilters
     */
    private function filters(array $properties): ObjectWriteMatchFilters
    {
        $register = new Register();
        $register->setId(6);
        $schema = new Schema();
        $schema->setId(12);
        $schema->setProperties($properties);
        $l10n = $this->createMock(IL10N::class);
        $l10n->method('t')->willReturnCallback(
            static fn (string $text, array $args): string => vsprintf(str_replace(['%1$s', '%2$s'], ['%s', '%s'], $text), $args)
        );

        return new ObjectWriteMatchFilters(new ObjectWritePlan([], $this->createMock(IUser::class), $register, $schema), $l10n);
    }

    public function testRegisterAndSchemaAlwaysFilter(): void
    {
        $this->assertSame(['register' => 6, 'schema' => 12], $this->filters([])->all);
    }

    public function testDeclaredPropertyFiltersByName(): void
    {
        $filters = $this->filters(['kenteken' => ['type' => 'string'], 'name' => ['type' => 'string']]);

        $filters->add('kenteken', 'AB-12-CD');
        $filters->add('name', 'declared wins over metadata');

        $this->assertSame('AB-12-CD', $filters->all['kenteken']);
        $this->assertSame('declared wins over metadata', $filters->all['name']);
        $this->assertArrayNotHasKey('@self', $filters->all);
    }

    public function testMetadataNamesFilterUnderSelf(): void
    {
        $filters = $this->filters(['kenteken' => ['type' => 'string']]);

        $filters->add('slug', 'zaak-1');
        $filters->add('@self.owner', 'ines');

        $this->assertSame(['slug' => 'zaak-1', 'owner' => 'ines'], $filters->all['@self']);
    }

    public function testUnknownSelfFieldIsRefused(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('metadata field "colour"');

        $this->filters([])->add('@self.colour', 'blue');
    }

    public function testUndeclaredNameIsRefusedOnASchemaWithProperties(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The match names "kleur"');

        $this->filters(['kenteken' => ['type' => 'string']])->add('kleur', 'rood');
    }

    public function testSchemaWithoutPropertiesTakesAnyName(): void
    {
        $filters = $this->filters([]);

        $filters->add('kleur', 'rood');

        $this->assertSame('rood', $filters->all['kleur']);
    }
}
