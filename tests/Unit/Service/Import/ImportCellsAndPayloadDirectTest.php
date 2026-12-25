<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for import methods only reached through a whole base before:
 * BaserowCells::value per field type (links, selects, numbers, ratings, files,
 * empty cells), ImportRowPayload::idOf and the payload helpers around it
 * (id before @self.id before uuid, blank ids read as none, the target id per
 * decision), and the AppImport accessors.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ImportPreviewRow;
use OCA\OpenRegister\Kernel\Contracts\Value\AppImport;
use OCA\OpenRegister\Service\Import\BaserowCells;
use OCA\OpenRegister\Service\Import\ImportRowPayload;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ImportCellsAndPayloadDirectTest extends TestCase
{
    private const OPTIONS = [
        'select_options' => [
            ['id' => 1, 'value' => 'Open'],
            'not an option',
            ['id' => '2', 'value' => 'Gesloten'],
        ],
    ];

    /**
     * @return array<string, array{0: mixed, 1: array<string, mixed>, 2: mixed}>
     */
    public static function cells(): array
    {
        return [
            'null is empty'                     => [null, ['type' => 'number'], null],
            'empty text is empty'               => ['', ['type' => 'text'], null],
            'zero stays a value'                => ['0', ['type' => 'number'], 0],
            'text kept as is'                   => ['Project A', ['type' => 'text'], 'Project A'],
            'no type reads as text'             => [['x'], [], ['x']],
            'unknown type kept'                 => [true, ['type' => 'boolean'], true],
            'links by id or by row'             => [[3, ['id' => 7, 'value' => 'T'], ['value' => 'no id']], ['type' => 'link_row'], ['3', '7', '']],
            'a single link'                     => [5, ['type' => 'link_row'], ['5']],
            'single select by option id'        => [2, ['type' => 'single_select'] + self::OPTIONS, 'Gesloten'],
            'single select unknown id kept'     => [9, ['type' => 'single_select'] + self::OPTIONS, '9'],
            'single select no options'          => ['1', ['type' => 'single_select'], '1'],
            'multiple select by option id'      => [[1, '2', 4], ['type' => 'multiple_select'] + self::OPTIONS, ['Open', 'Gesloten', '4']],
            'multiple select non scalar'        => [[[1]], ['type' => 'multiple_select'], [null]],
            'number from text'                  => ['12.5', ['type' => 'number'], 12.5],
            'integer number from text'          => ['42', ['type' => 'number'], 42],
            'number not numeric kept'           => ['n/a', ['type' => 'number'], 'n/a'],
            'rating as integer'                 => ['4', ['type' => 'rating'], 4],
        ];
    }

    #[DataProvider('cells')]
    public function testABaserowCellReadsAsANeutralValue(mixed $raw, array $field, mixed $expected): void
    {
        self::assertSame($expected, (new BaserowCells())->value($raw, $field));
    }

    public function testABaserowFileCellReadsItsVisibleNameSizeTypeAndUrl(): void
    {
        $raw = [
            [
                'visible_name' => ' offerte.pdf ',
                'size'         => 2048,
                'mime_type'    => 'application/pdf',
                'url'          => 'https://baserow.test/media/a.pdf',
                'name'         => 'a.pdf',
            ],
            ['visible_name' => '', 'url' => '', 'name' => ''],
        ];

        self::assertSame(
            [[
                'name'  => 'offerte.pdf',
                'size'  => 2048,
                'mime'  => 'application/pdf',
                'url'   => 'https://baserow.test/media/a.pdf',
                'entry' => 'a.pdf',
            ]],
            (new BaserowCells())->value($raw, ['type' => 'file'])
        );
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: ?string}>
     */
    public static function objects(): array
    {
        return [
            'id first'                => [['id' => 'a', '@self' => ['id' => 'b'], 'uuid' => 'c'], 'a'],
            '@self id second'         => [['@self' => ['id' => 'b'], 'uuid' => 'c'], 'b'],
            'uuid last'               => [['uuid' => 'c'], 'c'],
            'none'                    => [['naam' => 'x'], null],
            'blank id'                => [['id' => ''], null],
            'a number is no id'       => [['id' => 12], null],
            'null id falls through'   => [['id' => null, 'uuid' => 'c'], 'c'],
        ];
    }

    #[DataProvider('objects')]
    public function testTheIdOfAnImportedObject(array $object, ?string $expected): void
    {
        self::assertSame($expected, ImportRowPayload::idOf($object));
    }

    public function testTheTargetIdFollowsTheDecision(): void
    {
        $object = ['naam' => 'x'];

        $update = ImportRowPayload::withTargetId($object, ['decision' => ImportPreviewRow::DECISION_UPDATE, 'targetUuid' => 'u-1']);
        self::assertSame('u-1', $update['@self']['id']);

        $create = ImportRowPayload::withTargetId($object, ['decision' => ImportPreviewRow::DECISION_CREATE, 'targetUuid' => 'u-1']);
        self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $create['@self']['id']);

        self::assertSame($object, ImportRowPayload::withTargetId($object, ['decision' => ImportPreviewRow::DECISION_SKIP, 'targetUuid' => 'u-1']));
    }

    public function testARefusalCarriesTheReasonAndNoTarget(): void
    {
        self::assertSame(
            ['decision' => 'refuse', 'reason' => 'Geen sleutel', 'targetUuid' => null, 'candidates' => [], 'payload' => ['a' => 1]],
            ImportRowPayload::refusal('Geen sleutel', ['a' => 1])
        );
        self::assertSame(
            'The column mapping refused this row. source column "A": empty; source column "B": not a date',
            ImportRowPayload::mappingRefusal([['source' => 'A', 'message' => 'empty'], ['source' => 'B', 'message' => 'not a date']])
        );
    }

    public function testAnAppImportReadsItsExtensionAndInfoOrNothing(): void
    {
        $data = ['info' => ['title' => 'Dossiq'], 'x-openregister' => ['type' => 'app']];
        $full = new AppImport(appId: 'dossiq', data: $data, version: '1.2.0', force: true);
        $bare = new AppImport(appId: 'dossiq', data: [], version: '1.2.0', force: false);

        self::assertSame(['type' => 'app'], $full->extension());
        self::assertSame(['title' => 'Dossiq'], $full->info());
        self::assertSame([], $bare->extension());
        self::assertSame([], $bare->info());
        self::assertSame('dossiq', $full->appId);
        self::assertTrue($full->force);
    }
}
