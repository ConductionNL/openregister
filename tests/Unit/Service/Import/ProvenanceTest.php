<?php

/**
 * Unit tests for a migration record's provenance.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Import
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

use OCA\OpenRegister\Service\Import\Provenance;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Provenance reads, carries and strips a migration record's origin.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-a-migration-record-is-matched-on-its-provenance
 */
#[CoversClass(Provenance::class)]
final class ProvenanceTest extends TestCase
{

    /**
     * A well-formed MigrationRecord.
     *
     * @return array<string, mixed> The record.
     */
    private function record(): array
    {
        return [
            'kind'       => 'issue',
            'data'       => ['title' => 'Broken login'],
            'provenance' => ['provider' => 'redmine', 'sourceIdentifier' => '42', 'readAt' => '2026-12-01T10:00:00Z'],
            'match'      => ['matchable' => true],
        ];

    }//end record()

    /**
     * The row key and the match key are the same reserved name.
     *
     * @return void
     */
    public function testReservedKeys(): void
    {
        $this->assertSame(expected: '@provenance', actual: Provenance::ROW_KEY);
        $this->assertSame(expected: '@provenance', actual: Provenance::MATCH_KEY);

    }//end testReservedKeys()

    /**
     * A record with data and a usable provenance is a MigrationRecord, with or without a match block.
     *
     * @return void
     */
    public function testIsRecordAcceptsAWellFormedRecord(): void
    {
        $this->assertTrue(condition: Provenance::isRecord(entry: $this->record()));

        $withoutMatch = $this->record();
        unset($withoutMatch['match']);
        $this->assertTrue(condition: Provenance::isRecord(entry: $withoutMatch));

    }//end testIsRecordAcceptsAWellFormedRecord()

    /**
     * Missing data, a missing provenance block, or a provenance without provider or identifier is not a record.
     *
     * @return void
     */
    public function testIsRecordRejectsIncompleteEntries(): void
    {
        $noData = $this->record();
        unset($noData['data']);
        $this->assertFalse(condition: Provenance::isRecord(entry: $noData));

        $scalarData         = $this->record();
        $scalarData['data'] = 'title';
        $this->assertFalse(condition: Provenance::isRecord(entry: $scalarData));

        $noProvenance = $this->record();
        unset($noProvenance['provenance']);
        $this->assertFalse(condition: Provenance::isRecord(entry: $noProvenance));

        $noIdentifier = $this->record();
        $noIdentifier['provenance']['sourceIdentifier'] = '   ';
        $this->assertFalse(condition: Provenance::isRecord(entry: $noIdentifier));

        $this->assertFalse(condition: Provenance::isRecord(entry: ['title' => 'plain row']));

    }//end testIsRecordRejectsIncompleteEntries()

    /**
     * The row data is the record's data with the provenance under the row key, as text.
     *
     * @return void
     */
    public function testRowDataCarriesTheProvenanceUnderTheRowKey(): void
    {
        $entry = $this->record();
        $entry['provenance']['sourceIdentifier'] = 42;

        $this->assertSame(
            expected: [
                'title'       => 'Broken login',
                '@provenance' => ['provider' => 'redmine', 'sourceIdentifier' => '42', 'matchable' => true],
            ],
            actual: Provenance::rowData(entry: $entry)
        );

    }//end testRowDataCarriesTheProvenanceUnderTheRowKey()

    /**
     * Only an explicit false makes a record unmatchable; a missing match block means matchable.
     *
     * @return void
     */
    public function testRowDataMatchableIsFalseOnlyWhenTheRecordSaysSo(): void
    {
        $unmatchable                       = $this->record();
        $unmatchable['match']['matchable'] = false;
        $this->assertFalse(condition: Provenance::rowData(entry: $unmatchable)['@provenance']['matchable']);

        $withoutMatch = $this->record();
        unset($withoutMatch['match']);
        $this->assertTrue(condition: Provenance::rowData(entry: $withoutMatch)['@provenance']['matchable']);

    }//end testRowDataMatchableIsFalseOnlyWhenTheRecordSaysSo()

    /**
     * Splitting row data strips the provenance and returns it read.
     *
     * @return void
     */
    public function testSplitStripsAndReadsTheProvenance(): void
    {
        [$data, $provenance] = Provenance::split(data: Provenance::rowData(entry: $this->record()));

        $this->assertSame(expected: ['title' => 'Broken login'], actual: $data);
        $this->assertInstanceOf(expected: Provenance::class, actual: $provenance);
        $this->assertSame(expected: 'redmine', actual: $provenance->provider);
        $this->assertSame(expected: '42', actual: $provenance->sourceIdentifier);
        $this->assertTrue(condition: $provenance->matchable);

    }//end testSplitStripsAndReadsTheProvenance()

    /**
     * Row data without a provenance, or with a non-array one, splits into the data without the key and no provenance.
     *
     * @return void
     */
    public function testSplitWithoutAUsableProvenance(): void
    {
        $this->assertSame(expected: [['a' => 1], null], actual: Provenance::split(data: ['a' => 1]));
        $this->assertSame(expected: [['a' => 1], null], actual: Provenance::split(data: ['a' => 1, '@provenance' => 'redmine:42']));
        $this->assertSame(
            expected: [['a' => 1], null],
            actual: Provenance::split(data: ['a' => 1, '@provenance' => ['provider' => 'redmine']])
        );

    }//end testSplitWithoutAUsableProvenance()

    /**
     * Provider and identifier are trimmed, scalars become text, and matchable defaults to true.
     *
     * @return void
     */
    public function testFromArrayTrimsAndDefaultsToMatchable(): void
    {
        $provenance = Provenance::fromArray(value: ['provider' => '  jira ', 'sourceIdentifier' => 7]);

        $this->assertNotNull(actual: $provenance);
        $this->assertSame(expected: 'jira', actual: $provenance->provider);
        $this->assertSame(expected: '7', actual: $provenance->sourceIdentifier);
        $this->assertTrue(condition: $provenance->matchable);

        $this->assertFalse(
            condition: Provenance::fromArray(value: ['provider' => 'jira', 'sourceIdentifier' => '7', 'matchable' => false])->matchable
        );

    }//end testFromArrayTrimsAndDefaultsToMatchable()

    /**
     * A non-scalar, empty or blank provider or identifier gives no provenance.
     *
     * @return void
     */
    public function testFromArrayRejectsMissingOrUnusableParts(): void
    {
        $this->assertNull(actual: Provenance::fromArray(value: []));
        $this->assertNull(actual: Provenance::fromArray(value: ['provider' => 'jira']));
        $this->assertNull(actual: Provenance::fromArray(value: ['provider' => '', 'sourceIdentifier' => '7']));
        $this->assertNull(actual: Provenance::fromArray(value: ['provider' => ['jira'], 'sourceIdentifier' => '7']));
        $this->assertNull(actual: Provenance::fromArray(value: ['provider' => 'jira', 'sourceIdentifier' => " \t"]));

    }//end testFromArrayRejectsMissingOrUnusableParts()

    /**
     * The provider is at most 64 bytes and the identifier at most 255.
     *
     * @return void
     */
    public function testFromArrayEnforcesTheLengthLimits(): void
    {
        $this->assertNotNull(actual: Provenance::fromArray(value: ['provider' => str_repeat('p', 64), 'sourceIdentifier' => str_repeat('i', 255)]));
        $this->assertNull(actual: Provenance::fromArray(value: ['provider' => str_repeat('p', 65), 'sourceIdentifier' => '1']));
        $this->assertNull(actual: Provenance::fromArray(value: ['provider' => 'p', 'sourceIdentifier' => str_repeat('i', 256)]));

    }//end testFromArrayEnforcesTheLengthLimits()
}//end class
