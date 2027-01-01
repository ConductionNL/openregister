<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for the archival carriers no test named: the run objects
 * start from their empty outcome (SourceScan, SeedRun, NominationRun), a
 * nomination cause needs only its trigger, the value carriers keep what
 * they are given, and MdtoTerms pins the MDTO list names and values.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Archival\CsvLine;
use OCA\OpenRegister\Service\Archival\DestructionCopyTarget;
use OCA\OpenRegister\Service\Archival\ListVersion;
use OCA\OpenRegister\Service\Archival\MdtoTerms;
use OCA\OpenRegister\Service\Archival\NominationCause;
use OCA\OpenRegister\Service\Archival\NominationRun;
use OCA\OpenRegister\Service\Archival\OutcomeWrite;
use OCA\OpenRegister\Service\Archival\PartialExclusion;
use OCA\OpenRegister\Service\Archival\RequestedCategory;
use OCA\OpenRegister\Service\Archival\RetentionExtension;
use OCA\OpenRegister\Service\Archival\RetentionScanCriteria;
use OCA\OpenRegister\Service\Archival\RowWrite;
use OCA\OpenRegister\Service\Archival\SeededRow;
use OCA\OpenRegister\Service\Archival\SeedRun;
use OCA\OpenRegister\Service\Archival\SourceScan;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ArchivalCarriersTest extends TestCase
{
    public function testSourceScanStartsWithNothingFound(): void
    {
        $criteria = new RetentionScanCriteria(static fn (): bool => true, 10);
        $scan     = new SourceScan(['register' => 1], $criteria);

        self::assertSame(['objects' => [], 'scanned' => 0, 'truncated' => false], $scan->outcome);
        self::assertSame(['register' => 1], $scan->source);
        self::assertSame($criteria, $scan->criteria);
    }

    public function testSeedRunStartsWithZeroCountsAndNoFailures(): void
    {
        $table = new RegisterSchema(new Register(), new Schema());
        $run   = new SeedRun($table, null);

        self::assertSame([], $run->stored);
        self::assertSame(['created' => 0, 'updated' => 0, 'unchanged' => 0, 'kept' => 0, 'failed' => []], $run->result);
        self::assertSame($table, $run->table);
        self::assertNull($run->appId);
    }

    public function testNominationRunStartsUnclassified(): void
    {
        $object = new ObjectEntity();
        $schema = new Schema();
        $run    = new NominationRun($object, $schema);

        self::assertSame([[], null, []], [$run->archive, $run->classification, $run->derived]);
        self::assertSame($object, $run->object);
        self::assertSame($schema, $run->schema);
    }

    public function testNominationCauseNeedsOnlyItsTrigger(): void
    {
        $bare = new NominationCause('schedule');
        self::assertSame(['schedule', null, null], [$bare->trigger, $bare->actor, $bare->reason]);

        $manual = new NominationCause('manual', 'archivist', 'Dossier closed');
        self::assertSame(['manual', 'archivist', 'Dossier closed'], [$manual->trigger, $manual->actor, $manual->reason]);
    }

    /**
     * @return array<string, array{0: object, 1: array<string, mixed>}>
     */
    public static function carriers(): array
    {
        return [
            'csv line'           => [new CsvLine('a;b', 3), ['text' => 'a;b', 'number' => 3]],
            'list version'       => [new ListVersion('2020', null), ['version' => '2020', 'source' => null]],
            'requested category' => [
                new RequestedCategory('category', ['1.1']),
                ['property' => 'category', 'value' => ['1.1']],
            ],
            'row write'          => [new RowWrite(['a' => 1], 'u-1'), ['data' => ['a' => 1], 'uuid' => 'u-1']],
            'seeded row'         => [new SeededRow(['a' => 1], 'created'), ['row' => ['a' => 1], 'outcome' => 'created']],
            'outcome write'      => [
                new OutcomeWrite('e-1', 'destroyed', 'object'),
                ['entryUuid' => 'e-1', 'verb' => 'destroyed', 'what' => 'object'],
            ],
            'copy target'        => [
                new DestructionCopyTarget('/a.pdf', 'files', 'u-2'),
                ['path' => '/a.pdf', 'location' => 'files', 'uuid' => 'u-2'],
            ],
            'extension'          => [new RetentionExtension('P5Y', 'Lopend bezwaar'), ['period' => 'P5Y', 'reason' => 'Lopend bezwaar']],
            'partial exclusion'  => [
                new PartialExclusion([4], [4 => 'held'], 'P1Y'),
                ['excludedIds' => [4], 'reasons' => [4 => 'held'], 'extensionPeriod' => 'P1Y'],
            ],
        ];
    }

    /**
     * Each carrier holds exactly the values it was built with.
     *
     * @param object               $carrier  The carrier under test.
     * @param array<string, mixed> $expected Its public properties.
     *
     * @return void
     */
    #[DataProvider('carriers')]
    public function testValueCarriersKeepWhatTheyAreGiven(object $carrier, array $expected): void
    {
        self::assertSame($expected, get_object_vars($carrier));
    }

    public function testMdtoTermsPinTheListNamesAndValues(): void
    {
        self::assertSame('Aggregatieniveaus', MdtoTerms::AGGREGATION_LEVEL_LIST);
        self::assertSame(['Archief', 'Serie', 'Dossier', 'Archiefstuk'], MdtoTerms::AGGREGATION_LEVELS);
        self::assertSame('BeperkingGebruikTypeLijst', MdtoTerms::USE_RESTRICTION_LIST);
        self::assertSame(['Geen beperking', 'Nader te bepalen', 'Overig'], MdtoTerms::USE_RESTRICTION_TYPES);
    }
}//end class
