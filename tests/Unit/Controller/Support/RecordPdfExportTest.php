<?php
/**
 * Unit tests for RecordPdfExport: the gate, renderer and refusals of the single record PDF export.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-single-record-exports-as-a-pdf
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\RecordPdfExport;
use OCA\OpenRegister\Controller\Support\RecordPdfRefusals;
use OCA\OpenRegister\Service\Export\ExportGateInterface;
use OCA\OpenRegister\Service\ExportService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The bundle keeps the gate and renderer it is given, and its refusals log through its logger.
 *
 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-single-record-exports-as-a-pdf
 */
#[CoversClass(RecordPdfExport::class)]
#[UsesClass(RecordPdfRefusals::class)]
final class RecordPdfExportTest extends TestCase {

	/**
	 * The gate and renderer are the ones given.
	 *
	 * @return void
	 */
	public function testTheBundleKeepsItsGateAndRenderer(): void {
		$renderer = $this->createMock(ExportService::class);
		$gate     = $this->createMock(ExportGateInterface::class);

		$export = new RecordPdfExport(renderer: $renderer, gate: $gate, logger: $this->createMock(LoggerInterface::class));

		$this->assertSame($renderer, $export->renderer);
		$this->assertSame($gate, $export->gate);
	}//end testTheBundleKeepsItsGateAndRenderer()

	/**
	 * An unexpected failure is answered as a 500 and logged through the bundle's logger.
	 *
	 * @return void
	 */
	public function testTheRefusalsLogThroughTheBundlesLogger(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error');

		$export = new RecordPdfExport(
			renderer: $this->createMock(ExportService::class),
			gate: $this->createMock(ExportGateInterface::class),
			logger: $logger
		);

		$this->assertInstanceOf(RecordPdfRefusals::class, $export->refusals);
		$this->assertSame(500, $export->refusals->forFailure(error: new RuntimeException('disk full'))->getStatus());
	}//end testTheRefusalsLogThroughTheBundlesLogger()
}//end class
