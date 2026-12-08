<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct calls of public lib/Service methods no test called by name:
 * MdtoBestandGenerator::identification (lower-cased checksum, SHA-256
 * source) and ::missingInputs (each unusable input named per file),
 * DetectorEvaluation::fromStored (refused without types or detector) and
 * ::reportFor (types only while the detector is the current one),
 * ObjectSlugBackfillRequest::scope and the icons of three built-in
 * integration providers.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Edepot;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Anonymisation\DetectorEvaluation;
use OCA\OpenRegister\Service\Anonymisation\DetectorVersion;
use OCA\OpenRegister\Service\Edepot\MdtoBestandGenerator;
use OCA\OpenRegister\Service\Edepot\MdtoDocumentWriter;
use OCA\OpenRegister\Service\Integration\BuiltinProviders\AuditTrailProvider;
use OCA\OpenRegister\Service\Integration\BuiltinProviders\NotesProvider;
use OCA\OpenRegister\Service\Integration\BuiltinProviders\TasksProvider;
use OCA\OpenRegister\Service\Object\ObjectSlugBackfillRequest;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

class MdtoBestandAndDetectorEvaluationDirectTest extends TestCase
{
    private function generator(): MdtoBestandGenerator
    {
        return new MdtoBestandGenerator($this->createMock(MdtoDocumentWriter::class));
    }

    public function testIdentificationIsTheLowerCasedChecksum(): void
    {
        $this->assertSame(
            ['kenmerk' => str_repeat('ab', 32), 'bron' => 'SHA-256'],
            $this->generator()->identification(['checksum' => str_repeat('AB', 32)])
        );
    }

    public function testMissingInputsNamesEachUnusableInputPerFile(): void
    {
        $good = [
            'name'         => 'besluit.pdf',
            'format'       => 'application/pdf',
            'size'         => 1024,
            'checksum'     => str_repeat('a', 64),
            'checksumDate' => '2026-12-06T14:00:00Z',
        ];
        $bad = [
            'name'         => '',
            'size'         => -1,
            'checksum'     => str_repeat('g', 64),
            'checksumDate' => '2026-12-06',
        ];

        $this->assertSame([], $this->generator()->missingInputs([$good, array_merge($good, ['checksumDate' => '2026-12-06T14:00:00.5+01:00'])]));
        $this->assertSame(
            [
                'file[1].name',
                'file[1].format',
                'file[1].size (a non-negative integer)',
                'file[1].checksum (a SHA-256)',
                'file[1].checksumDate (an xsd:dateTime)',
            ],
            $this->generator()->missingInputs([$good, $bad])
        );
    }

    private function detector(string $modelVersion, string $changedAt = '2026-12-01'): array
    {
        $fields = ['engine' => 'presidio', 'model' => 'nl', 'modelVersion' => $modelVersion, 'changedAt' => $changedAt];
        return (new DetectorVersion($fields))->jsonSerialize();
    }

    public function testFromStoredNeedsTypesAndDetector(): void
    {
        $this->assertNull(DetectorEvaluation::fromStored(null));
        $this->assertNull(DetectorEvaluation::fromStored(['types' => []]));
        $this->assertNull(DetectorEvaluation::fromStored(['detector' => [], 'types' => 'BSN']));

        $stored = DetectorEvaluation::fromStored(['detector' => $this->detector('1'), 'types' => ['BSN' => ['recall' => 1.0]], 'corpusVersion' => 3]);
        $this->assertNotNull($stored);
        $this->assertSame('3', $stored->corpusVersion);
        $this->assertSame('', $stored->method);
        $this->assertSame(['BSN' => ['recall' => 1.0]], $stored->types);
    }

    public function testReportCarriesTypesOnlyForTheCurrentDetector(): void
    {
        $stored = DetectorEvaluation::fromStored(['detector' => $this->detector('1'), 'types' => ['BSN' => ['recall' => 1.0]]]);

        $current = $stored->reportFor(new DetectorVersion($this->detector('1', '2026-12-06')));
        $this->assertTrue($current['current']);
        $this->assertSame(['BSN' => ['recall' => 1.0]], $current['types']);

        $stale = $stored->reportFor(new DetectorVersion($this->detector('2')));
        $this->assertFalse($stale['current']);
        $this->assertArrayNotHasKey('types', $stale);
    }

    public function testBackfillScopeAndProviderIcons(): void
    {
        $register = new Register();
        $schema   = new Schema();
        $scope    = (new ObjectSlugBackfillRequest($register, $schema, true))->scope();
        $this->assertSame([$register, $schema], [$scope->register, $scope->schema]);

        $icon = static fn (string $class): string => (new ReflectionClass($class))->newInstanceWithoutConstructor()->getIcon();
        $this->assertSame('CommentTextOutline', $icon(NotesProvider::class));
        $this->assertSame('History', $icon(AuditTrailProvider::class));
        $this->assertSame('CheckboxMarkedOutline', $icon(TasksProvider::class));
    }
}
