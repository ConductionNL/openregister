<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for the Service/Gdpr carriers no test named: an erasure
 * preview asks for its subject by exact match, with its type and without
 * its erase mode; a retention sweep starts with an empty summary at the
 * moment and dry-run flag it was given; an evidence harvest keeps its case,
 * data and merge; a processing marker keeps its operation, state and reason.
 * Every constructor field is read-only.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Gdpr;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Error;
use OCA\OpenRegister\Service\Gdpr\Erasure\ErasurePreviewRun;
use OCA\OpenRegister\Service\Gdpr\Evidence\EvidenceHarvestRun;
use OCA\OpenRegister\Service\Gdpr\Evidence\EvidenceMerge;
use OCA\OpenRegister\Service\Gdpr\ProcessingMarker;
use OCA\OpenRegister\Service\Gdpr\Retention\RetentionSweepRun;
use PHPUnit\Framework\TestCase;

class GdprRunCarriersTest extends TestCase
{
    public function testAnErasurePreviewAsksForItsSubjectByExactMatchWithItsType(): void
    {
        $run   = new ErasurePreviewRun(subjectId: '999993653', type: 'bsn', eraseMode: 'anonymise');
        $query = $run->query();

        $this->assertSame('999993653', $query->subjectId);
        $this->assertSame('bsn', $query->type);
        $this->assertSame('exact', $query->mode);
        $this->assertSame('anonymise', $run->eraseMode);
    }

    public function testAnErasurePreviewWithoutATypeAsksWithoutOne(): void
    {
        $run = new ErasurePreviewRun(subjectId: 'jan@example.org', type: null, eraseMode: 'delete');

        $this->assertNull($run->query()->type);
        $this->assertNotSame($run->query(), $run->query());

        $this->expectException(Error::class);
        $run->eraseMode = 'anonymise';
    }

    public function testARetentionSweepStartsWithAnEmptySummaryAtItsMoment(): void
    {
        $run = new RetentionSweepRun(now: 1796536000, dryRun: true);

        $this->assertSame(1796536000, $run->now);
        $this->assertTrue($run->dryRun);
        $this->assertSame([], $run->summary);

        $run->summary['expired'] = 3;
        $this->assertSame(['expired' => 3], $run->summary);

        $this->assertFalse((new RetentionSweepRun(now: 0, dryRun: false))->dryRun);

        $this->expectException(Error::class);
        $run->dryRun = false;
    }

    public function testAnEvidenceHarvestKeepsItsCaseDataAndMerge(): void
    {
        $data  = ['evidence' => [['contentHash' => 'abc']]];
        $merge = new EvidenceMerge($data);
        $run   = new EvidenceHarvestRun(caseUuid: 'case-1', data: $data, merge: $merge);

        $this->assertSame('case-1', $run->caseUuid);
        $this->assertSame($data, $run->data);
        $this->assertSame($merge, $run->merge);
        $this->assertFalse($run->merge->changed());

        $this->expectException(Error::class);
        $run->caseUuid = 'case-2';
    }

    public function testAProcessingMarkerKeepsItsOperationStateAndReason(): void
    {
        $marker = new ProcessingMarker(op: 'restrict', active: true, reason: 'objection pending');

        $this->assertSame('restrict', $marker->op);
        $this->assertTrue($marker->active);
        $this->assertSame('objection pending', $marker->reason);
        $this->assertFalse((new ProcessingMarker(op: 'restrict', active: false, reason: ''))->active);

        $this->expectException(Error::class);
        $marker->active = false;
    }
}
