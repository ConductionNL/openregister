<?php

/**
 * SearchRenderNeed decides whether list rows may skip the full render.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\SearchRenderNeed;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A list answers like a single read only when nothing asked for rendering and no schema needs it.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
#[CoversClass(SearchRenderNeed::class)]
#[UsesClass(Schema::class)]
final class SearchRenderNeedTest extends TestCase
{

    /**
     * Queries and extends, and whether they ask for the render.
     *
     * @return array<string, array{array, array, bool}>
     */
    public static function askings(): array
    {
        return [
            'nothing asked'              => [[], [], false],
            'empty values asked'         => [['_fields' => [], '_filter' => '', '_unset' => null], [], false],
            'an extend'                  => [[], ['register'], true],
            'a fields selection'         => [['_fields' => ['title']], [], true],
            'a filter'                   => [['_filter' => ['status' => 'open']], [], true],
            'an unset'                   => [['_unset' => ['secret']], [], true],
            'unrelated query parameters' => [['_limit' => 10, 'status' => 'open'], [], false],
        ];
    }//end askings()

    /**
     * The query asks for rendering when it names an extend, fields, a filter or an unset.
     *
     * @param array $query  The search query.
     * @param array $extend The extends.
     * @param bool  $asked  The expected answer.
     *
     * @return void
     */
    #[DataProvider('askings')]
    public function testAskedByTheQuery(array $query, array $extend, bool $asked): void
    {
        $this->assertSame($asked, (new SearchRenderNeed())->asked(query: $query, extend: $extend));
    }//end testAskedByTheQuery()

    /**
     * Serialised schemas, and whether any of them needs the render.
     *
     * @return array<string, array{array, bool}>
     */
    public static function declarations(): array
    {
        $plain       = ['properties' => ['title' => ['type' => 'string']]];
        $authorized  = ['properties' => ['title' => ['type' => 'string'], 'salary' => ['authorization' => ['read' => ['hr']]]]];
        $lensed      = ['properties' => [], 'configuration' => [Schema::LENS_ANNOTATION => ['public' => ['title']]]];
        $emptyLensed = ['properties' => [], 'configuration' => [Schema::LENS_ANNOTATION => []]];

        return [
            'no schemas'                   => [[], false],
            'a plain schema'               => [[$plain], false],
            'an empty authorization'       => [[['properties' => ['salary' => ['authorization' => []]]]], false],
            'an empty lens annotation'     => [[$emptyLensed], false],
            'a schema without properties'  => [[['properties' => null]], false],
            'something that is no schema'  => [['not a schema', 42, null], false],
            'property authorization'       => [[$authorized], true],
            'a lens'                       => [[$lensed], true],
            'one of several'               => [[$plain, $plain, $lensed], true],
            'property authorization later' => [[$plain, $authorized], true],
        ];
    }//end declarations()

    /**
     * Serialised schemas need the render when one declares property authorization or a lens.
     *
     * @param array $schemas The schemas.
     * @param bool  $needed  The expected answer.
     *
     * @return void
     */
    #[DataProvider('declarations')]
    public function testDeclaredBySerialisedSchemas(array $schemas, bool $needed): void
    {
        $this->assertSame($needed, (new SearchRenderNeed())->declaredBy(schemas: $schemas));
    }//end testDeclaredBySerialisedSchemas()

    /**
     * A schema entity with a property authorization needs the render; one without does not.
     *
     * @return void
     */
    public function testDeclaredByASchemaEntity(): void
    {
        $plain = new Schema();
        $plain->setProperties(['title' => ['type' => 'string']]);

        $authorized = new Schema();
        $authorized->setProperties(['salary' => ['type' => 'number', 'authorization' => ['read' => ['hr']]]]);

        $need = new SearchRenderNeed();

        $this->assertFalse($need->declaredBy(schemas: [$plain]));
        $this->assertTrue($need->declaredBy(schemas: [$plain, $authorized]));
    }//end testDeclaredByASchemaEntity()
}//end class
