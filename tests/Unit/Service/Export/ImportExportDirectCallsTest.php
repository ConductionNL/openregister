<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for public import and export methods no test called before:
 * ExportAuditRecorder::recordCompletion and ::recordRefusal (the summary each
 * writes, the scope as audited target and actor, a mapper failure logged and
 * not thrown), RowsTable::labels (a list of columns keys itself, a map is kept),
 * BaseAttachments::names and ::listOf (only complete attachment entries count),
 * RegisterImportRoute::succeeded and ::failed and the SignedBundle getters.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Export;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Kernel\Contracts\Core\ExportOutcome;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Service\Export\ExportAuditRecorder;
use OCA\OpenRegister\Service\Export\ExportCompletion;
use OCA\OpenRegister\Service\Export\ExportRefusal;
use OCA\OpenRegister\Service\Export\ExportScope;
use OCA\OpenRegister\Service\Export\RowsTable;
use OCA\OpenRegister\Service\Gdpr\Export\SignedBundle;
use OCA\OpenRegister\Service\Import\BaseAttachments;
use OCA\OpenRegister\Service\RegisterImportRoute;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

class ImportExportDirectCallsTest extends TestCase
{
    /**
     * A recorder whose mapper keeps every outcome it is asked to record.
     *
     * @param array<int, ExportOutcome> $recorded Filled with the outcomes.
     * @param LoggerInterface|null      $logger   The logger, a mock when null.
     *
     * @return ExportAuditRecorder The recorder.
     */
    private function recorder(array &$recorded, ?LoggerInterface $logger = null): ExportAuditRecorder
    {
        $mapper = $this->createMock(AuditTrailMapperInterface::class);
        $mapper->method('recordExport')->willReturnCallback(
            static function (ExportOutcome $export) use (&$recorded): AuditTrail {
                $recorded[] = $export;
                return new AuditTrail();
            }
        );

        return new ExportAuditRecorder(new \OCA\OpenRegister\Db\AuditRecording\AuditTrailRecorder($mapper), $logger ?? $this->createMock(LoggerInterface::class));
    }

    public function testACompletionRecordsItsSummaryAgainstTheScope(): void
    {
        $recorded = [];
        $this->recorder($recorded)->recordCompletion(
            completion: new ExportCompletion(profile: 'p-1', rowCount: 12, format: 'csv', valueMode: 'rendered'),
            scope: new ExportScope(register: 3, schema: 7, actorId: 'ines')
        );

        self::assertCount(1, $recorded);
        self::assertSame('completed', $recorded[0]->outcome);
        self::assertSame(
            ['profile' => 'p-1', 'rowCount' => 12, 'format' => 'csv', 'valueMode' => 'rendered'],
            $recorded[0]->summary
        );
        self::assertSame(3, $recorded[0]->target->register);
        self::assertSame(7, $recorded[0]->target->schema);
        self::assertNull($recorded[0]->target->object);
        self::assertSame('ines', $recorded[0]->actorId);
    }

    public function testARefusalRecordsNoRowsTheExportVerbAndTheRule(): void
    {
        $recorded = [];
        $this->recorder($recorded)->recordRefusal(
            refusal: new ExportRefusal(profile: 'p-2', rule: 'no-export-right', reason: 'Geen exportrecht'),
            scope: new ExportScope(register: null, schema: null, actorId: null)
        );

        self::assertCount(1, $recorded);
        self::assertSame('refused', $recorded[0]->outcome);
        self::assertSame(
            ['profile' => 'p-2', 'rowCount' => 0, 'verb' => 'export', 'rule' => 'no-export-right', 'reason' => 'Geen exportrecht'],
            $recorded[0]->summary
        );
        self::assertNull($recorded[0]->target->register);
        self::assertNull($recorded[0]->target->schema);
        self::assertNull($recorded[0]->actorId);
    }

    public function testAnAuditTrailThatCannotBeWrittenIsLoggedAndTheExportGoesOn(): void
    {
        $mapper = $this->createMock(AuditTrailMapperInterface::class);
        $mapper->method('recordExport')->willThrowException(new RuntimeException('database gone'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error')->with(
            '[ExportAudit] Could not record the export',
            self::callback(
                static fn (array $context): bool => $context['outcome'] === 'refused'
                    && $context['summary']['rule'] === 'r'
                    && $context['error'] === 'database gone'
            )
        );

        (new ExportAuditRecorder(new \OCA\OpenRegister\Db\AuditRecording\AuditTrailRecorder($mapper), $logger))->recordRefusal(
            refusal: new ExportRefusal(profile: 'p', rule: 'r', reason: 'x'),
            scope: new ExportScope(register: 1, schema: null, actorId: null)
        );
    }

    public function testAListOfColumnsLabelsEachColumnWithItself(): void
    {
        $table = new RowsTable(title: 'Zaken', columns: ['naam', 2024, 'status'], rows: []);

        self::assertSame(['naam' => 'naam', '2024' => '2024', 'status' => 'status'], $table->labels());
        self::assertSame([], (new RowsTable(title: 'Leeg', columns: [], rows: []))->labels());
    }

    public function testAMapOfColumnsKeepsItsOwnLabels(): void
    {
        $columns = ['naam' => 'Naam', 'status' => 'Status van de zaak'];

        self::assertSame($columns, (new RowsTable(title: 'Zaken', columns: $columns, rows: []))->labels());
    }

    public function testOnlyCompleteAttachmentEntriesAreListedAndNamed(): void
    {
        $complete = ['name' => 'offerte.pdf', 'url' => '', 'entry' => 'files/offerte.pdf', 'size' => 10];
        $second   = ['name' => 'foto.jpg', 'url' => 'https://example.test/foto.jpg', 'entry' => ''];
        $cell     = [
            'skip' => 'not an attachment',
            'a'    => $complete,
            'b'    => ['name' => 'no-entry.pdf', 'url' => 'https://example.test/x'],
            'c'    => ['url' => 'https://example.test/y', 'entry' => 'y'],
            'd'    => $second,
            'e'    => ['name' => null, 'url' => 'u', 'entry' => 'e'],
        ];

        self::assertSame([$complete, $second], BaseAttachments::listOf($cell));
        self::assertSame(['offerte.pdf', 'foto.jpg'], BaseAttachments::names($cell));
    }

    public function testACellThatIsNoListHasNoAttachments(): void
    {
        self::assertSame([], BaseAttachments::listOf('offerte.pdf'));
        self::assertSame([], BaseAttachments::listOf(null));
        self::assertSame([], BaseAttachments::names(42));
        self::assertSame([], BaseAttachments::names([]));
    }

    public function testARegisterImportRouteReportsBothOutcomesWithItsPathAndRoute(): void
    {
        $route = new RegisterImportRoute(path: '/apps/x/register.json', via: 'importer');

        self::assertSame(
            ['success' => true, 'path' => '/apps/x/register.json', 'via' => 'importer', 'message' => 'Imported'],
            $route->succeeded('Imported')
        );
        self::assertSame(
            ['success' => false, 'path' => '/apps/x/register.json', 'via' => 'importer', 'message' => 'Not found'],
            $route->failed('Not found')
        );
    }

    public function testASignedBundleHandsBackWhatItWasGivenAsAPdf(): void
    {
        $signed = new SignedBundle(bytes: '%PDF-1.7', contentHash: 'abc123', signed: true, signatureState: 'signed');
        $plain  = new SignedBundle(bytes: '', contentHash: '', signed: false, signatureState: 'unsigned');

        self::assertSame('%PDF-1.7', $signed->getBytes());
        self::assertSame('abc123', $signed->getContentHash());
        self::assertTrue($signed->isSigned());
        self::assertSame('signed', $signed->getSignatureState());
        self::assertSame('application/pdf', $signed->getMimeType());
        self::assertFalse($plain->isSigned());
        self::assertSame('unsigned', $plain->getSignatureState());
        self::assertSame('application/pdf', $plain->getMimeType());
    }
}
