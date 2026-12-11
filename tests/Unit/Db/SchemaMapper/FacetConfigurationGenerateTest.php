<?php

/**
 * Direct tests for FacetConfiguration::generate.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\SchemaMapper
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\SchemaMapper;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper\FacetConfiguration;
use PHPUnit\Framework\TestCase;

/**
 * Which properties become facets, and of what type, when a schema's facets are generated.
 */
class FacetConfigurationGenerateTest extends TestCase
{
    /**
     * Metadata facets are fixed; property facets follow the flag, common names, enums, date types and date-like names.
     *
     * @return void
     */
    public function testGenerateDecidesEachPropertysFacet(): void
    {
        $schema = new Schema();
        $schema->setProperties(
            [
                'Status' => ['type' => 'string'],
                'priority' => ['type' => 'string', 'facetable' => 'false'],
                'afdeling' => ['type' => 'string', 'facetable' => ' TRUE '],
                'besluitdatum' => ['type' => 'string', 'facetable' => true, 'format' => 'date'],
                'soort' => ['type' => 'string', 'enum' => ['a', 'b']],
                'leeg' => ['type' => 'string', 'enum' => []],
                'ingediend' => ['type' => 'datetime'],
                'lastModified' => ['type' => 'string'],
                'omschrijving' => ['type' => 'string'],
                'vlag' => ['type' => 'string', 'facetable' => 'misschien'],
                'kapot' => 'not-a-property',
            ]
        );

        (new FacetConfiguration())->generate($schema);
        $facets = $schema->getFacets();

        self::assertSame(
            [
                'register' => ['type' => 'terms'],
                'schema' => ['type' => 'terms'],
                'created' => ['type' => 'date_histogram', 'interval' => 'month'],
                'updated' => ['type' => 'date_histogram', 'interval' => 'month'],
                'published' => ['type' => 'date_histogram', 'interval' => 'month'],
                'owner' => ['type' => 'terms'],
            ],
            $facets['@self']
        );
        self::assertSame(
            [
                'Status' => ['type' => 'terms'],
                'afdeling' => ['type' => 'terms'],
                'besluitdatum' => ['type' => 'date_histogram', 'interval' => 'month'],
                'soort' => ['type' => 'terms'],
                'ingediend' => ['type' => 'date_histogram', 'interval' => 'month'],
                'lastModified' => ['type' => 'date_histogram', 'interval' => 'month'],
            ],
            $facets['object_fields']
        );
    }//end testGenerateDecidesEachPropertysFacet()

    /**
     * A schema without properties gets only the metadata facets.
     *
     * @return void
     */
    public function testGenerateWithoutPropertiesHasNoObjectFacets(): void
    {
        $schema = new Schema();
        (new FacetConfiguration())->generate($schema);

        self::assertSame([], $schema->getFacets()['object_fields']);
        self::assertCount(6, $schema->getFacets()['@self']);
    }//end testGenerateWithoutPropertiesHasNoObjectFacets()
}//end class
