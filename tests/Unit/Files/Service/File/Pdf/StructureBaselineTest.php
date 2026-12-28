<?php

/**
 * StructureBaseline: the option and tag count before a replacement, and the measurement built from them.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Files\Service\File\Pdf
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File\Pdf;

use ddn\sapp\PDFDoc;
use OCA\OpenRegister\Files\Service\File\Pdf\PdfStructureInspector;
use OCA\OpenRegister\Files\Service\File\Pdf\PdfStructureMeter;
use OCA\OpenRegister\Files\Service\File\Pdf\StructureBaseline;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The baseline keeps the raw option, null included, and the before count reaches the measurement unchanged.
 */
#[CoversClass(StructureBaseline::class)]
final class StructureBaselineTest extends TestCase {

	/**
	 * The raw option keeps its three states, and the count is kept as given.
	 *
	 * @return void
	 */
	public function testTheRawOptionAndTheCountAreKept(): void {
		$auto = new StructureBaseline(rawOption: null, tagCountBefore: 6);
		$off  = new StructureBaseline(rawOption: false, tagCountBefore: 0);

		$this->assertNull($auto->rawOption);
		$this->assertSame(6, $auto->tagCountBefore);
		$this->assertFalse($off->rawOption);
		$this->assertSame(0, $off->tagCountBefore);
	}//end testTheRawOptionAndTheCountAreKept()

	/**
	 * The meter carries the baseline into its measurement and measures the after count on the document.
	 *
	 * @return void
	 */
	public function testTheMeasurementStartsFromTheBaseline(): void {
		$inspector = $this->createMock(PdfStructureInspector::class);
		$inspector->method('countStructElements')->willReturn(2);
		$inspector->method('isTagged')->willReturn(true);

		$measurement = (new PdfStructureMeter(structureInspector: $inspector))
			->measureReplaced(doc: $this->createMock(PDFDoc::class), before: new StructureBaseline(rawOption: true, tagCountBefore: 5));

		$this->assertTrue($measurement->rawOption);
		$this->assertSame(5, $measurement->tagCountBefore);
		$this->assertSame(2, $measurement->tagCountAfter);
		$this->assertTrue($measurement->structureIntactAfter);
	}//end testTheMeasurementStartsFromTheBaseline()
}//end class
