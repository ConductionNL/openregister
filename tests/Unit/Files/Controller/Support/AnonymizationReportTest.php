<?php

/**
 * Unit tests for AnonymizationReport.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Controller\Support;

use OCA\OpenRegister\Files\Controller\Support\AnonymizationReport;
use OCA\OpenRegister\Kernel\Contracts\StructurePreservation;
use OCA\OpenRegister\Service\FileServiceInterface;
use OCP\Files\Node;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for AnonymizationReport: the response body, its completeness and what is logged.
 */
class AnonymizationReportTest extends TestCase {

	/**
	 * The file service.
	 *
	 * @var FileServiceInterface&MockObject
	 */
	private FileServiceInterface&MockObject $files;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The report under test.
	 *
	 * @var AnonymizationReport
	 */
	private AnonymizationReport $report;

	/**
	 * Mock the file service and the logger.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->files  = $this->createMock(FileServiceInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->report = new AnonymizationReport(fileService: $this->files, logger: $this->logger);
	}

	/**
	 * The file ids name the original and the anonymized copy with its path.
	 *
	 * @return void
	 */
	public function testFileIdsNameBothFiles(): void {
		$node = $this->createMock(Node::class);
		$node->method('getId')->willReturn(42);
		$node->method('getPath')->willReturn('/alice/files/doc-anon.pdf');
		$this->assertSame(
			['original_file_id' => 7, 'anonymized_file_id' => 42, 'anonymized_path' => '/alice/files/doc-anon.pdf'],
			$this->report->fileIds(7, $node)
		);
	}

	/**
	 * With no residual entities the run is complete; the profile loses its mask forms.
	 *
	 * @return void
	 */
	public function testACompleteRunCountsEntitiesAndTrimsTheProfile(): void {
		$this->files->method('getLastResidualEntities')->willReturn([]);
		$data = $this->report->responseData(
			[[['text' => 'Jan'], ['text' => 'Piet']], ['name' => 'gdpr', 'maskForms' => ['x' => 'y']]],
			['original_file_id' => 7]
		);
		$this->assertSame(
			[
				'success'           => true,
				'complete'          => true,
				'message'           => 'File anonymized successfully',
				'original_file_id'  => 7,
				'entities_replaced' => 2,
				'residual_count'    => 0,
				'residual_entities' => [],
				'profile'           => ['name' => 'gdpr'],
			],
			$data
		);
	}

	/**
	 * Residual entities make the run incomplete and say so; a missing profile stays null.
	 *
	 * @return void
	 */
	public function testResidualEntitiesMakeTheRunIncomplete(): void {
		$this->files->method('getLastResidualEntities')->willReturn([['type' => 'PERSON'], ['type' => 'EMAIL']]);
		$data = $this->report->responseData([[], null], []);
		$this->assertFalse($data['complete']);
		$this->assertSame(2, $data['residual_count']);
		$this->assertSame(0, $data['entities_replaced']);
		$this->assertStringStartsWith('File anonymized, but some entities could not be fully removed', $data['message']);
		$this->assertNull($data['profile']);
	}

	/**
	 * The response adds the structure preservation and the verification when the run produced them, and logs success.
	 *
	 * @return void
	 */
	public function testResponseAddsStructureAndVerification(): void {
		$this->files->method('getLastStructurePreservation')->willReturn(new StructurePreservation(true, false, 12, 9, ['flattened']));
		$this->files->method('getLastVerification')->willReturn(['route' => 'ocr', 'count' => 0]);
		$this->logger->expects($this->once())->method('info')->with(
			'[FileTextController] File anonymized successfully',
			$this->callback(
				static fn (array $context): bool => $context['original_file_id'] === 7
					&& $context['anonymized_file_id'] === 42
					&& $context['complete'] === true
					&& $context['residual_count'] === 0
					&& array_key_exists('residual_entities', $context) === false
			)
		);

		$data = $this->report->response($this->body(complete: true))->getData();

		$this->assertSame(
			['requested' => true, 'preserved' => false, 'tagCountBefore' => 12, 'tagCountAfter' => 9, 'lossReasons' => ['flattened']],
			$data['structurePreservation']
		);
		$this->assertSame(['route' => 'ocr', 'count' => 0], $data['verification']);
	}

	/**
	 * Without structure or verification results neither key is added; an incomplete run logs its residue.
	 *
	 * @return void
	 */
	public function testResponseLeavesOutAbsentResultsAndLogsResidue(): void {
		$this->files->method('getLastStructurePreservation')->willReturn(null);
		$this->files->method('getLastVerification')->willReturn(null);
		$this->logger->expects($this->once())->method('info')
			->with('[FileTextController] File anonymized with residual entities', $this->anything());

		$data = $this->report->response($this->body(complete: false))->getData();

		$this->assertArrayNotHasKey('structurePreservation', $data);
		$this->assertArrayNotHasKey('verification', $data);
		$this->assertSame($this->body(complete: false), $data);
	}

	/**
	 * A response body as responseData() builds it.
	 *
	 * @param bool $complete Whether the run was complete.
	 *
	 * @return array
	 */
	private function body(bool $complete): array {
		return [
			'success'            => true,
			'complete'           => $complete,
			'original_file_id'   => 7,
			'anonymized_file_id' => 42,
			'anonymized_path'    => '/a.pdf',
			'entities_replaced'  => 1,
			'residual_count'     => 0,
			'residual_entities'  => [],
		];
	}
}
