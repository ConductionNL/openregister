<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Folding top-level `x-openregister-*` annotations and the `x-schema-org`
 * marker of a schema document into its configuration, directly.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\Schema;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\Schema\TopLevelAnnotationFold;
use PHPUnit\Framework\TestCase;

class TopLevelAnnotationFoldTest extends TestCase
{
    public function testADocumentWithoutAnnotationsIsUnchanged(): void
    {
        $object = ['title' => 'Zaak', 'configuration' => 'not an array', 'x-other' => 1];

        self::assertSame($object, (new TopLevelAnnotationFold())->folded($object));
    }

    public function testAnnotationsMoveIntoTheConfigurationAndWin(): void
    {
        $folded = (new TopLevelAnnotationFold())->folded([
            'title'                     => 'Zaak',
            'x-openregister-lifecycle'  => ['states' => ['open']],
            'x-openregister-retention'  => 'P5Y',
            'configuration'             => ['x-openregister-retention' => 'P1Y', 'objectNameField' => 'naam'],
        ]);

        self::assertSame(
            [
                'title'         => 'Zaak',
                'configuration' => [
                    'x-openregister-retention' => 'P5Y',
                    'objectNameField'          => 'naam',
                    'x-openregister-lifecycle' => ['states' => ['open']],
                ],
            ],
            $folded
        );
    }

    public function testAConfigurationThatIsNotAMapIsReplaced(): void
    {
        $folded = (new TopLevelAnnotationFold())->folded(['x-openregister-icon' => 'mdi-briefcase', 'configuration' => 'x']);

        self::assertSame(['configuration' => ['x-openregister-icon' => 'mdi-briefcase']], $folded);
    }

    public function testTheSchemaOrgMarkerMovesUnlessTheConfigurationHasOne(): void
    {
        $fold = new TopLevelAnnotationFold();

        self::assertSame(
            ['configuration' => ['x-schema-org' => 'Person']],
            $fold->folded(['x-schema-org' => 'Person'])
        );
        self::assertSame(
            ['configuration' => ['x-schema-org' => 'Organization']],
            $fold->folded(['x-schema-org' => 'Person', 'configuration' => ['x-schema-org' => 'Organization']])
        );
    }

    public function testTheOoapiAnnotationMovesUnlessTheConfigurationHasOne(): void
    {
        $fold = new TopLevelAnnotationFold();

        self::assertSame(
            ['properties' => [], 'configuration' => ['autoPublish' => false, 'x-ooapi' => ['resource' => 'course']]],
            $fold->folded(['properties' => [], 'x-ooapi' => ['resource' => 'course'], 'configuration' => ['autoPublish' => false]])
        );
        self::assertSame(
            ['configuration' => ['x-ooapi' => ['resource' => 'program']]],
            $fold->folded(['x-ooapi' => ['resource' => 'course'], 'configuration' => ['x-ooapi' => ['resource' => 'program']]])
        );
    }

    public function testBothMarkersFoldInMarkerOrderAndOnlyTheUnnamedOneMoves(): void
    {
        $fold = new TopLevelAnnotationFold();

        self::assertSame(
            ['configuration' => ['x-schema-org' => 'Person', 'x-ooapi' => ['resource' => 'course']]],
            $fold->folded(['x-ooapi' => ['resource' => 'course'], 'x-schema-org' => 'Person'])
        );
        self::assertSame(
            ['configuration' => ['x-ooapi' => ['resource' => 'program'], 'x-schema-org' => 'Person']],
            $fold->folded(['x-schema-org' => 'Person', 'x-ooapi' => ['resource' => 'course'], 'configuration' => ['x-ooapi' => ['resource' => 'program']]])
        );
    }

    public function testTheSchemaEntityFoldsExactlyAsTheFoldDoes(): void
    {
        $document = [
            'title'                    => 'Zaak',
            'x-openregister-retention' => 'P5Y',
            'x-schema-org'             => 'Case',
            'configuration'            => ['objectNameField' => 'naam'],
        ];

        $folded = Schema::foldTopLevelAnnotations($document);

        self::assertSame((new TopLevelAnnotationFold())->folded($document), $folded);
        self::assertSame('P5Y', $folded['configuration']['x-openregister-retention']);
        self::assertArrayNotHasKey('x-openregister-retention', $folded);
    }
}
