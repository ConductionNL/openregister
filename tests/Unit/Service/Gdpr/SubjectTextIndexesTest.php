<?php

/**
 * Tests for SubjectTextIndexes and how SubjectRecords reads it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <dev@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Gdpr
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/gdpr-data-subject-rights/spec.md#requirement-discovery-also-finds-records-through-schema-declared-subject-id-fields
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Gdpr;

use OCA\OpenRegister\Service\Gdpr\Subject\SubjectDeclaredFieldIndex;
use OCA\OpenRegister\Service\Gdpr\Subject\SubjectDraftTextIndex;
use OCA\OpenRegister\Service\Gdpr\Subject\SubjectEntityIndex;
use OCA\OpenRegister\Service\Gdpr\Subject\SubjectObjectLoader;
use OCA\OpenRegister\Service\Gdpr\Subject\SubjectObjectWriter;
use OCA\OpenRegister\Service\Gdpr\SubjectRecords;
use OCA\OpenRegister\Service\Gdpr\SubjectTextIndexes;
use PHPUnit\Framework\TestCase;

/**
 * The text indexes reach SubjectRecords under the property names the request service reads.
 */
class SubjectTextIndexesTest extends TestCase
{

    /**
     * Both indexes default to none.
     *
     * @return void
     */
    public function testBothIndexesDefaultToNone(): void
    {
        $text = new SubjectTextIndexes();

        self::assertNull($text->declaredFields);
        self::assertNull($text->draftText);

    }//end testBothIndexesDefaultToNone()


    /**
     * The records expose the indexes they were given.
     *
     * @return void
     */
    public function testRecordsExposeTheGivenIndexes(): void
    {
        $declared = $this->createMock(SubjectDeclaredFieldIndex::class);
        $drafts   = $this->createMock(SubjectDraftTextIndex::class);

        $records = $this->records(text: new SubjectTextIndexes(declaredFields: $declared, draftText: $drafts));

        self::assertSame($declared, $records->declaredFields);
        self::assertSame($drafts, $records->draftText);

    }//end testRecordsExposeTheGivenIndexes()


    /**
     * Without text indexes the records search the entity index only.
     *
     * @return void
     */
    public function testRecordsWithoutTextIndexesExposeNeither(): void
    {
        $records = $this->records(text: null);

        self::assertNull($records->declaredFields);
        self::assertNull($records->draftText);

    }//end testRecordsWithoutTextIndexesExposeNeither()


    /**
     * Build the records around mocked core collaborators.
     *
     * @param SubjectTextIndexes|null $text The text indexes.
     *
     * @return SubjectRecords
     */
    private function records(?SubjectTextIndexes $text): SubjectRecords
    {
        return new SubjectRecords(
            index: $this->createMock(SubjectEntityIndex::class),
            loader: $this->createMock(SubjectObjectLoader::class),
            writer: $this->createMock(SubjectObjectWriter::class),
            text: $text
        );

    }//end records()
}//end class
