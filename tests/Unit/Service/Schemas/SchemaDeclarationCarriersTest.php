<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Small Service/Schemas pieces tests only reached through their callers:
 * a repeating-group check refuses with one located error, a cache slot keeps
 * its schema and key, and the reference-options factory builds the reader.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schemas;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Schemas\PropertyVocabularyException;
use OCA\OpenRegister\Service\Schemas\ReferenceOptionsReader;
use OCA\OpenRegister\Service\Schemas\ReferenceOptionsReaderInterface;
use OCA\OpenRegister\Service\Schemas\ReferenceOptionsReaders;
use OCA\OpenRegister\Service\Schemas\RepeatingGroupDeclarationRun;
use OCA\OpenRegister\Service\Schemas\SchemaCacheSlot;
use PHPUnit\Framework\TestCase;

class SchemaDeclarationCarriersTest extends TestCase
{
    public function testARepeatingGroupRefusalCarriesOneLocatedError(): void
    {
        $run = new RepeatingGroupDeclarationRun(['type' => 'array'], 'properties.betrokkenen');
        self::assertSame(['type' => 'array'], $run->property);
        self::assertSame('properties.betrokkenen', $run->path);

        $refusal = null;
        try {
            $run->refuse('repeating-group-items', 'A repeating group needs object items.');
        } catch (PropertyVocabularyException $caught) {
            $refusal = $caught;
        }

        self::assertInstanceOf(PropertyVocabularyException::class, $refusal);
        self::assertSame('A repeating group needs object items.', $refusal->getMessage());
        self::assertSame(
            [[
                'code'    => 'repeating-group-items',
                'key'     => 'repeatingGroup',
                'path'    => 'properties.betrokkenen',
                'message' => 'A repeating group needs object items.',
            ]],
            $refusal->getErrors()
        );
    }

    public function testACacheSlotKeepsItsSchemaAndKey(): void
    {
        $slot = new SchemaCacheSlot(12, 'openregister_schema_12');

        self::assertSame([12, 'openregister_schema_12'], [$slot->schemaId, $slot->cacheKey]);
    }

    public function testTheReferenceOptionsFactoryBuildsAFreshReader(): void
    {
        $reader = ReferenceOptionsReaders::create();

        self::assertInstanceOf(ReferenceOptionsReaderInterface::class, $reader);
        self::assertInstanceOf(ReferenceOptionsReader::class, $reader);
        self::assertNotSame($reader, ReferenceOptionsReaders::create());
    }
}
