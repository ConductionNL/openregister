<?php

/**
 * Direct tests for MdtoValueReader text(), textAt(), label() and matching().
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Edepot;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Edepot\MdtoValueReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Edepot\MdtoValueReader::class)]
final class MdtoValueReaderTextTest extends TestCase {

	/**
	 * Scalars become text; empty text, null, arrays and objects give null.
	 *
	 * @return void
	 */
	public function testTextKeepsNonEmptyScalarsOnly(): void {
		$reader = new MdtoValueReader();

		$this->assertSame('Besluit', $reader->text('Besluit'));
		$this->assertSame('0', $reader->text(0));
		$this->assertSame('0', $reader->text('0'));
		$this->assertSame('1.5', $reader->text(1.5));
		$this->assertSame('1', $reader->text(true));
		$this->assertNull($reader->text(false));
		$this->assertNull($reader->text(''));
		$this->assertNull($reader->text(null));
		$this->assertNull($reader->text(['Besluit']));
		$this->assertNull($reader->text(new \stdClass()));
	}//end testTextKeepsNonEmptyScalarsOnly()

	/**
	 * textAt reads a key of an array as text, and null for anything else.
	 *
	 * @return void
	 */
	public function testTextAtReadsAKeyAsText(): void {
		$reader = new MdtoValueReader();

		$this->assertSame('7', $reader->textAt(['termijn' => 7], 'termijn'));
		$this->assertNull($reader->textAt(['termijn' => ''], 'termijn'));
		$this->assertNull($reader->textAt(['termijn' => ['jaar' => 7]], 'termijn'));
		$this->assertNull($reader->textAt(['andere' => 7], 'termijn'));
		$this->assertNull($reader->textAt('termijn', 'termijn'));
		$this->assertNull($reader->textAt(null, 'termijn'));
	}//end testTextAtReadsAKeyAsText()

	/**
	 * label: the value itself when it is text, else its label, else its type.
	 *
	 * @return void
	 */
	public function testLabelFallsBackFromTextToLabelToType(): void {
		$reader = new MdtoValueReader();

		$this->assertSame('Vernietigen', $reader->label('Vernietigen'));
		$this->assertSame('Bewaren', $reader->label(['label' => 'Bewaren', 'type' => 'B']));
		$this->assertSame('B', $reader->label(['label' => '', 'type' => 'B']));
		$this->assertSame('B', $reader->label(['type' => 'B']));
		$this->assertNull($reader->label(['code' => 'B']));
		$this->assertNull($reader->label(''));
	}//end testLabelFallsBackFromTextToLabelToType()

	/**
	 * matching returns the first group of a match, null without one.
	 *
	 * @return void
	 */
	public function testMatchingReturnsTheFirstGroup(): void {
		$reader = new MdtoValueReader();

		$this->assertSame('2024-02-29', $reader->matching('2024-02-29', MdtoValueReader::XSD_DATE));
		$this->assertSame('2024-02-29', $reader->matching('2024-02-29T10:00:00Z', MdtoValueReader::XSD_DATE_PREFIX));
		$this->assertNull($reader->matching('2024-02-29T10:00:00Z', MdtoValueReader::XSD_DATE));
		$this->assertSame('2024', $reader->matching('2024', MdtoValueReader::XSD_DATE_UNION));
		$this->assertSame('2024-02', $reader->matching('2024-02', MdtoValueReader::XSD_DATE_UNION));
		$this->assertNull($reader->matching('24-02', MdtoValueReader::XSD_DATE_UNION));
		$this->assertNull($reader->matching(null, MdtoValueReader::XSD_DATE));
		$this->assertNull($reader->matching(['2024-02-29'], MdtoValueReader::XSD_DATE));
	}//end testMatchingReturnsTheFirstGroup()
}//end class
