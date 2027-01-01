<?php

/**
 * Covers SourceSchemaIds: numeric references pass through, slugs are looked up once, a failing lookup is not memoised.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Survivorship
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Survivorship;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Survivorship\SourceSchemaIds;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use RuntimeException;

/**
 * SourceSchemaIds resolves a source-schema reference to its numeric id and memoises only successes.
 */
#[CoversClass(\OCA\OpenRegister\Service\Survivorship\SourceSchemaIds::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class SourceSchemaIdsTest extends TestCase
{
    /**
     * The schema mapper.
     *
     * @var SchemaMapperInterface&MockObject
     */
    private SchemaMapperInterface&MockObject $schemas;

    /**
     * Start every case with an empty memo, which is static and lives across requests.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        (new ReflectionProperty(SourceSchemaIds::class, 'schemaIdCache'))->setValue(null, []);
        $this->schemas = $this->createMock(SchemaMapperInterface::class);
    }//end setUp()

    /**
     * Leave the memo empty for the next test class.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        (new ReflectionProperty(SourceSchemaIds::class, 'schemaIdCache'))->setValue(null, []);
        parent::tearDown();
    }//end tearDown()

    /**
     * An empty reference is unresolved and a numeric one is its own id, without a lookup.
     *
     * @return void
     */
    public function testEmptyAndNumericReferencesNeedNoLookup(): void
    {
        $this->schemas->expects($this->never())->method('find');
        $ids = new SourceSchemaIds(schemaMapper: $this->schemas);

        $this->assertSame('', $ids->resolve(ref: ''));
        $this->assertSame('42', $ids->resolve(ref: '42'));
    }//end testEmptyAndNumericReferencesNeedNoLookup()

    /**
     * A slug is looked up once without a register and then answered from the memo, also by a new instance.
     *
     * @return void
     */
    public function testASlugIsLookedUpOnceAndMemoised(): void
    {
        $schema = new Schema();
        $schema->setId(7);
        $this->schemas->expects($this->once())->method('find')->with('person')->willReturn($schema);

        $this->assertSame('7', (new SourceSchemaIds(schemaMapper: $this->schemas))->resolve(ref: 'person'));
        $this->assertSame('7', (new SourceSchemaIds(schemaMapper: $this->schemas))->resolve(ref: 'person'));
    }//end testASlugIsLookedUpOnceAndMemoised()

    /**
     * A lookup that throws answers '' and is not memoised, so a later call looks it up again.
     *
     * @return void
     */
    public function testAFailingLookupIsNotMemoised(): void
    {
        $schema = new Schema();
        $schema->setId(9);
        $this->schemas->expects($this->exactly(2))->method('find')->with('person')->willReturnOnConsecutiveCalls(
            $this->throwException(new RuntimeException('inside a save transaction')),
            $schema
        );
        $ids = new SourceSchemaIds(schemaMapper: $this->schemas);

        $this->assertSame('', $ids->resolve(ref: 'person'));
        $this->assertSame('9', $ids->resolve(ref: 'person'));
    }//end testAFailingLookupIsNotMemoised()
}//end class
