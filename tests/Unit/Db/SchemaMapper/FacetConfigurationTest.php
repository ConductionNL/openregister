<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * FacetConfiguration::generate directly, on a real Schema: the fixed @self
 * facets, an explicit facetable flag (boolean or the words true/false) over
 * every heuristic, common field names faceted by their declared type, and
 * enums, date types and date-like names detected otherwise.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\SchemaMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper\FacetConfiguration;
use PHPUnit\Framework\TestCase;

class FacetConfigurationTest extends TestCase
{
    /**
     * @param array<string, mixed> $properties The schema properties.
     *
     * @return array<string, mixed> The generated object_fields facets.
     */
    private function fields(array $properties): array
    {
        $schema = new Schema();
        $schema->setProperties($properties);

        (new FacetConfiguration())->generate($schema);

        return $schema->getFacets()['object_fields'];
    }

    public function testSelfFacetsAreAlwaysThere(): void
    {
        $schema = new Schema();
        $schema->setProperties([]);

        (new FacetConfiguration())->generate($schema);

        $facets = $schema->getFacets();
        $this->assertSame(['register', 'schema', 'created', 'updated', 'published', 'owner'], array_keys($facets['@self']));
        $this->assertSame(['type' => 'date_histogram', 'interval' => 'month'], $facets['@self']['created']);
        $this->assertSame(['type' => 'terms'], $facets['@self']['owner']);
        $this->assertSame([], $facets['object_fields']);
    }

    public function testCommonFieldNamesFacetByDeclaredType(): void
    {
        $this->assertSame(
            [
                'Status'   => ['type' => 'terms'],
                'tags'     => ['type' => 'terms'],
                'state'    => ['type' => 'date_histogram', 'interval' => 'month'],
                'version'  => ['type' => 'date_histogram', 'interval' => 'month'],
            ],
            $this->fields(
                [
                    'Status'  => ['type' => 'string'],
                    'tags'    => ['type' => 'array'],
                    'state'   => ['type' => 'datetime'],
                    'version' => ['type' => 'string', 'format' => 'date'],
                    'title'   => ['type' => 'string'],
                ]
            )
        );
    }

    public function testExplicitFlagWinsOverHeuristics(): void
    {
        $this->assertSame(
            ['title' => ['type' => 'terms'], 'note' => ['type' => 'terms']],
            $this->fields(
                [
                    'status'    => ['type' => 'string', 'facetable' => false],
                    'createdOn' => ['type' => 'string', 'facetable' => ' FALSE '],
                    'title'     => ['type' => 'string', 'facetable' => true],
                    'note'      => ['type' => 'string', 'facetable' => 'True'],
                    'kind'      => ['type' => 'string', 'enum' => ['a'], 'facetable' => 'false'],
                ]
            )
        );
    }

    public function testDetectionByEnumDateTypeAndDateName(): void
    {
        $this->assertSame(
            [
                'kleur'     => ['type' => 'terms'],
                'deadline'  => ['type' => 'date_histogram', 'interval' => 'month'],
                'startDate' => ['type' => 'date_histogram', 'interval' => 'month'],
                'modifiedAt' => ['type' => 'date_histogram', 'interval' => 'month'],
            ],
            $this->fields(
                [
                    'kleur'      => ['type' => 'string', 'enum' => ['rood', 'blauw']],
                    'leeg'       => ['type' => 'string', 'enum' => []],
                    'deadline'   => ['type' => 'date-time'],
                    'startDate'  => ['type' => 'string'],
                    'modifiedAt' => ['type' => 'string'],
                    'omschrijving' => ['type' => 'string'],
                    'odd'        => ['type' => 'string', 'facetable' => 'maybe'],
                    'broken'     => 'not a property',
                ]
            )
        );
    }
}
