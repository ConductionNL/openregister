<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ObjectSourceBinding::config directly: the configuration of the schema's
 * declared object source, empty when it declares none or no config.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\ObjectSourceBinding;
use PHPUnit\Framework\TestCase;

class ObjectSourceBindingTest extends TestCase
{
    /**
     * @param array<string, mixed>|null $configuration The schema configuration.
     *
     * @return Schema
     */
    private function schema(?array $configuration): Schema
    {
        $schema = new Schema();
        $schema->setConfiguration($configuration);

        return $schema;
    }

    public function testConfigOfTheDeclaredSource(): void
    {
        $schema = $this->schema(['x-openregister-object-source' => ['provider' => 'dbal', 'config' => ['table' => 'zaak']]]);

        $this->assertSame(['table' => 'zaak'], (new ObjectSourceBinding(null, null, $schema))->config());
    }

    public function testViewSourceCarriesTheView(): void
    {
        $schema = $this->schema(['x-openregister-view' => ['view' => 'open-zaken']]);

        $this->assertSame(['view' => 'open-zaken'], (new ObjectSourceBinding(null, null, $schema))->config());
    }

    public function testNoSourceOrNoConfigIsEmpty(): void
    {
        $this->assertSame([], (new ObjectSourceBinding(null, null, $this->schema(null)))->config());
        $this->assertSame(
            [],
            (new ObjectSourceBinding(null, null, $this->schema(['x-openregister-object-source' => ['provider' => 'dbal']])))->config()
        );
    }
}
