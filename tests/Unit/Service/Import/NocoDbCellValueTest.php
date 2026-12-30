<?php

/**
 * Covers NocoDbCellValue: each NocoDB cell type turned into its neutral value.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Import
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

use OCA\OpenRegister\Service\Import\NocoDbCellValue;
use OCA\OpenRegister\Service\Import\BaseAttachments;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * NocoDbCellValue turns links, labels, numbers, checkboxes and attachments into plain values.
 */
#[CoversClass(NocoDbCellValue::class)]
#[UsesClass(BaseAttachments::class)]
final class NocoDbCellValueTest extends TestCase
{
    /**
     * An empty cell is null, whatever its type.
     *
     * @return void
     */
    public function testAnEmptyCellIsNull(): void
    {
        $cells = new NocoDbCellValue();

        $this->assertNull($cells->of(raw: null, type: 'Number'));
        $this->assertNull($cells->of(raw: '', type: 'Links'));
        $this->assertNull($cells->of(raw: '', type: 'SingleLineText'));
    }//end testAnEmptyCellIsNull()

    /**
     * A link cell gives the linked row ids, from one record, a list of records or bare ids; a count is no link.
     *
     * @return void
     */
    public function testLinkCellsGiveTheLinkedRowIds(): void
    {
        $cells = new NocoDbCellValue();

        $this->assertSame(['7'], $cells->of(raw: ['Id' => 7, 'Title' => 'A'], type: 'LinkToAnotherRecord'));
        $this->assertSame(['1', '2', '3'], $cells->of(raw: [['Id' => 1], ['id' => '2'], 3, ['Title' => 'no id'], [[]]], type: 'Links'));
        $this->assertSame([], $cells->of(raw: 4, type: 'Links'));
    }//end testLinkCellsGiveTheLinkedRowIds()

    /**
     * Whole-number columns give integers, decimal columns floats, and a value that is not numeric stays as given.
     *
     * @return void
     */
    public function testNumbersFollowTheColumnType(): void
    {
        $cells = new NocoDbCellValue();

        $this->assertSame(42, $cells->of(raw: '42', type: 'Number'));
        $this->assertSame(4, $cells->of(raw: '4', type: 'Rating'));
        $this->assertSame(2026, $cells->of(raw: 2026, type: 'Year'));
        $this->assertSame(1.5, $cells->of(raw: '1.5', type: 'Decimal'));
        $this->assertSame(10.0, $cells->of(raw: '10', type: 'Currency'));
        $this->assertSame(0.25, $cells->of(raw: 0.25, type: 'Percent'));
        $this->assertSame(3600.0, $cells->of(raw: '3600', type: 'Duration'));
        $this->assertSame('n/a', $cells->of(raw: 'n/a', type: 'Number'));
        $this->assertSame('n/a', $cells->of(raw: 'n/a', type: 'Decimal'));
    }//end testNumbersFollowTheColumnType()

    /**
     * A multi-select cell gives its labels, from a comma-separated string or a list.
     *
     * @return void
     */
    public function testMultiSelectGivesTheLabels(): void
    {
        $cells = new NocoDbCellValue();

        $this->assertSame(['red', 'green'], $cells->of(raw: ' red, ,green ', type: 'MultiSelect'));
        $this->assertSame(['1', 'blue'], $cells->of(raw: [1, 'blue'], type: 'MultiSelect'));
    }//end testMultiSelectGivesTheLabels()

    /**
     * A checkbox gives a boolean, an attachment the neutral attachment list, and any other type the cell as given.
     *
     * @return void
     */
    public function testCheckboxAttachmentAndOtherTypes(): void
    {
        $cells = new NocoDbCellValue();

        $this->assertTrue($cells->of(raw: 1, type: 'Checkbox'));
        $this->assertFalse($cells->of(raw: 0, type: 'Checkbox'));
        $this->assertSame('hello', $cells->of(raw: 'hello', type: 'SingleLineText'));

        $attachments = $cells->of(
            raw: [['title' => 'a.pdf', 'size' => 12, 'mimetype' => 'application/pdf', 'url' => 'https://example.org/a.pdf']],
            type: 'Attachment'
        );
        $this->assertIsArray($attachments);
        $this->assertCount(1, $attachments);
        $this->assertSame('a.pdf', $attachments[0]['name']);
    }//end testCheckboxAttachmentAndOtherTypes()
}//end class
