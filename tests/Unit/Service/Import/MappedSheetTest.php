<?php

/**
 * MappedSheet: a worksheet together with the column mapping its header row produced.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Import
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Service\Import\MappedSheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * @spec openspec/specs/data-import-export/spec.md
 */
#[CoversClass(MappedSheet::class)]
class MappedSheetTest extends TestCase
{
    public function testKeepsTheWorksheetAndTheMappingItWasBuiltWith(): void
    {
        $sheet   = $this->createMock(Worksheet::class);
        $mapping = ['A' => 'name', 'B' => 'email'];

        $mapped = new MappedSheet($sheet, $mapping);

        $this->assertSame($sheet, $mapped->sheet);
        $this->assertSame($mapping, $mapped->columnMapping);
    }

    public function testAnEmptyMappingIsKeptAsEmpty(): void
    {
        $mapped = new MappedSheet($this->createMock(Worksheet::class), []);

        $this->assertSame([], $mapped->columnMapping);
    }

    public function testBothPropertiesAreReadonly(): void
    {
        foreach (['sheet', 'columnMapping'] as $name) {
            $this->assertTrue((new ReflectionProperty(MappedSheet::class, $name))->isReadOnly(), $name);
        }
    }
}
