<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct calls of the six public Import/Export methods no test called:
 * BaseImportPlanner::read / ::proposer / ::formats (delegate to the reader and
 * hand out the proposer it was built with), PublicExportResult::pages (at
 * least one page, rounded up), ExportRunRecorder::listVisible (nothing for an
 * anonymous viewer, own runs unless the viewer sees every run, an expired run
 * named expired and never downloadable) and HtmlToOdt::convert (an
 * `office:text` element with headings and paragraphs).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Export;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use OCA\OpenRegister\Db\ExportRun;
use OCA\OpenRegister\Db\ExportRunMapper;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\Export\ExportPage;
use OCA\OpenRegister\Service\Export\ExportRunRecorder;
use OCA\OpenRegister\Service\Export\ExportRunViewer;
use OCA\OpenRegister\Service\Export\Odt\HtmlToOdt;
use OCA\OpenRegister\Service\Export\PublicExportResult;
use OCA\OpenRegister\Service\Import\BaseImportPlanner;
use OCA\OpenRegister\Service\Import\BaseSchemaProposer;
use OCA\OpenRegister\Service\Import\BaseSetReader;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\IRootFolder;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class ImportExportUncalledDirectTest extends TestCase
{
    public function testPlannerDelegatesToReaderAndProposer(): void
    {
        $reader = $this->createMock(BaseSetReader::class);
        $reader->expects($this->once())->method('formats')->willReturn(['access', 'csv']);
        $reader->expects($this->once())->method('read')->with('csv', '/tmp/x.csv')->willThrowException(new \RuntimeException('unreadable'));
        $proposer = $this->createStub(BaseSchemaProposer::class);
        $planner  = new BaseImportPlanner($reader, $proposer);

        $this->assertSame(['access', 'csv'], $planner->formats());
        $this->assertSame($proposer, $planner->proposer());
        $this->expectExceptionMessage('unreadable');
        $planner->read('csv', '/tmp/x.csv');
    }

    public function testPagesIsAtLeastOneAndRoundsUp(): void
    {
        $this->assertSame(1, (new PublicExportResult(null, ''))->pages());
        $this->assertSame(3, (new PublicExportResult(null, '', new ExportPage(1, 10), 21))->pages());
        $this->assertSame(2, (new PublicExportResult(null, '', new ExportPage(2, 10), 20))->pages());
    }

    private function exportRun(int $id, ?int $fileId, ?string $expiresAt, string $status=ExportRun::STATUS_AVAILABLE): ExportRun
    {
        $run = new ExportRun();
        $run->setId($id);
        $run->setFileId($fileId);
        $run->setStatus($status);
        if ($expiresAt !== null) {
            $run->setExpiresAt(new DateTime($expiresAt));
        }

        return $run;
    }

    public function testListVisibleScopesAndNamesExpiredRuns(): void
    {
        $mapper = $this->createMock(ExportRunMapper::class);
        $mapper->expects($this->exactly(2))->method('listForActor')->willReturnCallback(
            fn (?string $actor, ListQuery $query): array => match ($actor) {
                'jan' => [
                    $this->exportRun(1, 7, '2026-12-07 00:00:00'),
                    $this->exportRun(2, 8, '2026-12-05 00:00:00'),
                    $this->exportRun(3, null, null),
                    $this->exportRun(4, 9, null, ExportRun::STATUS_EXPIRED),
                ],
                null => [],
            }
        );
        $time = $this->createStub(ITimeFactory::class);
        $time->method('getDateTime')->willReturn(new DateTime('2026-12-06 12:00:00'));
        $recorder = new ExportRunRecorder($mapper, $this->createStub(IRootFolder::class), $time, $this->createStub(LoggerInterface::class));

        $this->assertSame([], $recorder->listVisible(new ExportRunViewer(null), new ListQuery()));
        $this->assertSame([], $recorder->listVisible(new ExportRunViewer(''), new ListQuery()));

        $rows = $recorder->listVisible(new ExportRunViewer('jan'), new ListQuery());
        $this->assertSame([false, true, false, true], array_column($rows, 'expired'));
        $this->assertSame([true, false, false, false], array_column($rows, 'downloadable'));

        $this->assertSame([], $recorder->listVisible(new ExportRunViewer('beheer', true), new ListQuery()));
    }

    public function testConvertBuildsAnOfficeTextElement(): void
    {
        $text = (new HtmlToOdt())->convert('<html><body><h1>Besluit</h1><p>Toegekend.</p></body></html>');

        $this->assertSame('office:text', $text->nodeName);
        $this->assertSame(HtmlToOdt::NS_OFFICE, $text->namespaceURI);
        $this->assertSame(1, $text->getElementsByTagNameNS(HtmlToOdt::NS_TEXT, 'h')->length);
        $this->assertSame('Besluit', $text->getElementsByTagNameNS(HtmlToOdt::NS_TEXT, 'h')->item(0)->textContent);
        $this->assertStringContainsString('Toegekend.', $text->textContent);

        $this->assertSame(0, (new HtmlToOdt())->convert('')->childNodes->length);
    }
}
