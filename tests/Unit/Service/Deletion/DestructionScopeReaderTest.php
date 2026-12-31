<?php

/**
 * Tests for DestructionScopeReader
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Deletion
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Deletion;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Deletion\DestructionScope;
use OCA\OpenRegister\Service\Deletion\DestructionScopeReader;
use PHPUnit\Framework\TestCase;

/**
 * The destruction scope a schema declares, split into known members and unknown names.
 */
class DestructionScopeReaderTest extends TestCase
{


    /**
     * A schema whose archive block holds the given destruction scope value.
     *
     * @param mixed $declared The value under the destructionScope key.
     *
     * @return Schema The schema.
     */
    private static function schema(mixed $declared): Schema
    {
        $schema = new Schema();
        $schema->setArchive([DestructionScope::SCHEMA_KEY => $declared]);
        return $schema;

    }//end schema()


    /**
     * No schema declares nothing.
     *
     * @return void
     */
    public function testNoSchemaDeclaresNothing(): void
    {
        $this->assertSame(['scope' => [], 'unknown' => []], (new DestructionScopeReader())->declaredOn(schema: null));

    }//end testNoSchemaDeclaresNothing()


    /**
     * A schema without an archive block declares nothing.
     *
     * @return void
     */
    public function testSchemaWithoutAnArchiveDeclaresNothing(): void
    {
        $this->assertSame(['scope' => [], 'unknown' => []], (new DestructionScopeReader())->declaredOn(schema: new Schema()));

    }//end testSchemaWithoutAnArchiveDeclaresNothing()


    /**
     * A schema without the key declares nothing.
     *
     * @return void
     */
    public function testSchemaWithoutTheKeyDeclaresNothing(): void
    {
        $schema = new Schema();
        $schema->setArchive(['retention' => 'P1Y']);

        $this->assertSame(['scope' => [], 'unknown' => []], (new DestructionScopeReader())->declaredOn(schema: $schema));

    }//end testSchemaWithoutTheKeyDeclaresNothing()


    /**
     * A value that is not a list declares nothing.
     *
     * @return void
     */
    public function testNonListValueDeclaresNothing(): void
    {
        $result = (new DestructionScopeReader())->declaredOn(schema: self::schema(declared: DestructionScope::NOTES));

        $this->assertSame(['scope' => [], 'unknown' => []], $result);

    }//end testNonListValueDeclaresNothing()


    /**
     * Known members land in scope and other names in unknown, in declared order.
     *
     * @return void
     */
    public function testMembersAndUnknownNamesAreSplit(): void
    {
        $declared = [DestructionScope::NOTES, 'thumbnails', DestructionScope::FILES, 'drafts'];

        $result = (new DestructionScopeReader())->declaredOn(schema: self::schema(declared: $declared));

        $this->assertSame([DestructionScope::NOTES, DestructionScope::FILES], $result['scope']);
        $this->assertSame(['thumbnails', 'drafts'], $result['unknown']);

    }//end testMembersAndUnknownNamesAreSplit()


    /**
     * Names are trimmed, duplicates are dropped and non-string entries are ignored.
     *
     * @return void
     */
    public function testNamesAreTrimmedDedupedAndFiltered(): void
    {
        $declared = [' ' . DestructionScope::VERSIONS . ' ', DestructionScope::VERSIONS, 42, null, ['notes'], ' extra', 'extra'];

        $result = (new DestructionScopeReader())->declaredOn(schema: self::schema(declared: $declared));

        $this->assertSame([DestructionScope::VERSIONS], $result['scope']);
        $this->assertSame(['extra'], $result['unknown']);

    }//end testNamesAreTrimmedDedupedAndFiltered()


    /**
     * Every member of the scope is recognised.
     *
     * @return void
     */
    public function testEveryMemberIsRecognised(): void
    {
        $result = (new DestructionScopeReader())->declaredOn(schema: self::schema(declared: DestructionScope::MEMBERS));

        $this->assertSame(array_values(DestructionScope::MEMBERS), $result['scope']);
        $this->assertSame([], $result['unknown']);

    }//end testEveryMemberIsRecognised()


}//end class
