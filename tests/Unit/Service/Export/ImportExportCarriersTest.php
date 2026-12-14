<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for the import and export carriers no test named:
 * ProjectionRun (fields read from the profile once, rendered only for the
 * rendered value mode, stored when the mode is unset), ExportCompletion
 * (value mode optional), ExportTable, ExportAuditEntry, DryRunBatch,
 * ImportHandlerBuildRun (no app data path until one is set) and the
 * ImportLogTag prefix.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Export;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ExportProfile;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Configuration\ImportHandlerBuildRun;
use OCA\OpenRegister\Service\Configuration\ImportLogTag;
use OCA\OpenRegister\Service\Export\ExportAuditEntry;
use OCA\OpenRegister\Service\Export\ExportCompletion;
use OCA\OpenRegister\Service\Export\ExportScope;
use OCA\OpenRegister\Service\Export\ExportTable;
use OCA\OpenRegister\Service\Export\ProjectionRun;
use OCA\OpenRegister\Service\Import\DryRunBatch;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

class ImportExportCarriersTest extends TestCase
{
    /**
     * @return array<string, array{0: ?string, 1: bool}>
     */
    public static function valueModes(): array
    {
        return [
            'unset reads as stored' => [null, false],
            'stored'                => [ExportProfile::MODE_STORED, false],
            'rendered'              => [ExportProfile::MODE_RENDERED, true],
            'unknown is not rendered' => ['shown', false],
        ];
    }

    #[DataProvider('valueModes')]
    public function testProjectionRunIsRenderedOnlyForTheRenderedMode(?string $mode, bool $rendered): void
    {
        $profile = new ExportProfile();
        if ($mode !== null) {
            $profile->setValueMode($mode);
        }

        self::assertSame($rendered, (new ProjectionRun($profile, null))->rendered());
    }

    public function testProjectionRunReadsTheFieldsOnceAtConstruction(): void
    {
        $profile = new ExportProfile();
        $profile->setFields(json_encode(['title', 'status']));
        $schema = new Schema();

        $run = new ProjectionRun($profile, $schema);
        $profile->setFields(json_encode(['other']));

        self::assertSame(['title', 'status'], $run->fields);
        self::assertSame($profile, $run->profile);
        self::assertSame($schema, $run->schema);
    }

    public function testProjectionRunWithoutFieldsHoldsNone(): void
    {
        self::assertSame([], (new ProjectionRun(new ExportProfile(), null))->fields);
    }

    public function testExportCompletionValueModeIsOptional(): void
    {
        $plain = new ExportCompletion('zaken', 12, 'csv');
        self::assertSame('zaken', $plain->profile);
        self::assertSame(12, $plain->rowCount);
        self::assertSame('csv', $plain->format);
        self::assertNull($plain->valueMode);

        self::assertSame(ExportProfile::MODE_RENDERED, (new ExportCompletion('zaken', 0, 'xlsx', ExportProfile::MODE_RENDERED))->valueMode);
    }

    public function testExportTableAndAuditEntryKeepWhatTheyAreGiven(): void
    {
        $object = new ObjectEntity();
        $table  = new ExportTable([$object], ['title' => 'Title'], ['_name'], ['u-1' => 'One']);
        self::assertSame([$object], $table->objects);
        self::assertSame(['title' => 'Title'], $table->headers);
        self::assertSame(['_name'], $table->nameColumns);
        self::assertSame(['u-1' => 'One'], $table->uuidToNameMap);

        $scope = new ExportScope(3, 7, 'admin');
        $entry = new ExportAuditEntry('success', ['rows' => 2], $scope);
        self::assertSame('success', $entry->outcome);
        self::assertSame(['rows' => 2], $entry->summary);
        self::assertSame($scope, $entry->scope);
        self::assertSame([3, 7, 'admin'], [$scope->register, $scope->schema, $scope->actorId]);
    }

    public function testDryRunBatchKeepsItsObjectsSchemaAndStart(): void
    {
        $schema = new Schema();
        $batch  = new DryRunBatch([['title' => 'a']], $schema, 1.5);

        self::assertSame([['title' => 'a']], $batch->objects);
        self::assertSame($schema, $batch->schema);
        self::assertSame(1.5, $batch->startTime);
    }

    public function testImportHandlerBuildRunHasNoAppDataPathUntilSet(): void
    {
        $container = $this->createMock(ContainerInterface::class);
        $logger    = $this->createMock(LoggerInterface::class);

        $run = new ImportHandlerBuildRun($container, $logger);

        self::assertSame($container, $run->container);
        self::assertSame($logger, $run->logger);
        self::assertSame('', $run->appDataPath);
    }

    public function testImportLogTagIsTheHandlerPrefix(): void
    {
        self::assertSame('[ImportHandler] ', ImportLogTag::PREFIX);
    }
}//end class
