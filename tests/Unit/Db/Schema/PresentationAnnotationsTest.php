<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Reading the lens, list and geo-inheritance annotations off a schema
 * configuration, directly (before only through the schema serialisation).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\Schema;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\Schema\PresentationAnnotations;
use PHPUnit\Framework\TestCase;

class PresentationAnnotationsTest extends TestCase
{
    /**
     * The reader under test.
     *
     * @var PresentationAnnotations
     */
    private PresentationAnnotations $annotations;

    protected function setUp(): void
    {
        $this->annotations = new PresentationAnnotations();
    }

    public function testLensesKeepOnlyWellFormedNamedEntries(): void
    {
        $lenses = $this->annotations->lenses(
            [
                Schema::LENS_ANNOTATION => [
                    'owner'   => ['through' => 'case', 'property' => 'owner', 'label' => 'Eigenaar'],
                    'plain'   => ['through' => 'case', 'property' => 'status', 'label' => 12],
                    ''        => ['through' => 'case', 'property' => 'x'],
                    'noProp'  => ['through' => 'case'],
                    'empty'   => ['through' => '', 'property' => 'x'],
                    'scalar'  => 'case.owner',
                ],
            ]
        );

        self::assertSame(
            [
                'owner' => ['through' => 'case', 'property' => 'owner', 'label' => 'Eigenaar'],
                'plain' => ['through' => 'case', 'property' => 'status'],
            ],
            $lenses
        );
    }

    public function testLensesAreEmptyWithoutAnArrayAnnotation(): void
    {
        self::assertSame([], $this->annotations->lenses(null));
        self::assertSame([], $this->annotations->lenses([]));
        self::assertSame([], $this->annotations->lenses([Schema::LENS_ANNOTATION => 'owner']));
    }

    public function testListPresentationNormalisesColumnsAndSearchFields(): void
    {
        $list = $this->annotations->listPresentation(
            [
                Schema::LIST_ANNOTATION => [
                    'columns'      => ['title', '', ['property' => 'status', 'label' => 'Status'], ['property' => ''], ['label' => 'x'], 7],
                    'searchFields' => ['title', 'title', '', 3, 'summary'],
                ],
            ]
        );

        self::assertSame(
            [
                'columns'      => [['property' => 'title'], ['property' => 'status', 'label' => 'Status']],
                'searchFields' => ['title', 'summary'],
            ],
            $list
        );
    }

    public function testListPresentationDefaultsToEmptyLists(): void
    {
        $empty = ['columns' => [], 'searchFields' => []];

        self::assertSame($empty, $this->annotations->listPresentation(null));
        self::assertSame($empty, $this->annotations->listPresentation([Schema::LIST_ANNOTATION => 'title']));
        self::assertSame($empty, $this->annotations->listPresentation([Schema::LIST_ANNOTATION => []]));
    }

    public function testGeoInheritanceReadsTheFromList(): void
    {
        $from = $this->annotations->geoInheritance(
            [
                Schema::GEO_INHERITANCE_ANNOTATION => [
                    'from' => ['address', ['through' => 'parcel', 'label' => 'Perceel'], ['through' => 5]],
                ],
            ]
        );

        self::assertSame([['through' => 'address'], ['through' => 'parcel', 'label' => 'Perceel']], $from);
    }

    public function testGeoInheritanceNeedsAFromArray(): void
    {
        self::assertSame([], $this->annotations->geoInheritance(null));
        self::assertSame([], $this->annotations->geoInheritance([Schema::GEO_INHERITANCE_ANNOTATION => ['from' => 'address']]));
        self::assertSame([], $this->annotations->geoInheritance([Schema::GEO_INHERITANCE_ANNOTATION => 'address']));
    }
}
