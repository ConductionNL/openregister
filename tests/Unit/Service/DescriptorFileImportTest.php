<?php

/**
 * Tests for DescriptorFileImport: one descriptor file's forced import, and what it reports.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/register-descriptor-admin/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\AppImport;
use OCA\OpenRegister\Service\AppConfigurationImporterInterface;
use OCA\OpenRegister\Service\DescriptorFileImport;
use OCA\OpenRegister\Service\RegisterDescriptorService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for DescriptorFileImport.
 */
class DescriptorFileImportTest extends TestCase {

	private AppConfigurationImporterInterface&MockObject $importer;
	private LoggerInterface&MockObject $logger;
	private DescriptorFileImport $fileImport;

	protected function setUp(): void {
		parent::setUp();
		$this->importer   = $this->createMock(AppConfigurationImporterInterface::class);
		$this->logger     = $this->createMock(LoggerInterface::class);
		$this->fileImport = new DescriptorFileImport(configurationService: $this->importer, logger: $this->logger);
	}

	public function testAFileImportIsForcedUnderTheAppAndReportsItsJob(): void {
		$this->importer->expects($this->once())->method('importApp')
			->with($this->callback(fn (AppImport $import): bool => $import->appId === 'larpinq' && $import->force === true && $import->version === '2.1.0'))
			->willReturn(['importJobId' => 'job-9']);

		$result = $this->fileImport->importFile(appId: 'larpinq', descriptor: ['file' => 'larpinq_register.json', 'data' => ['info' => ['version' => '2.1.0']]]);

		$this->assertTrue($result['success']);
		$this->assertSame(RegisterDescriptorService::PATH_DESCRIPTOR, $result['path']);
		$this->assertSame('OpenRegister (lib/Settings/larpinq_register.json)', $result['via']);
		$this->assertSame('job-9', $result['importJobId']);
		$this->assertSame('larpinq', $result['importAppId']);
	}

	public function testAnImportWithoutAJobIdReportsNone(): void {
		$this->importer->method('importApp')->willReturn(['importJobId' => '']);

		$result = $this->fileImport->importFile(appId: 'larpinq', descriptor: ['file' => 'f.json', 'data' => []]);

		$this->assertTrue($result['success']);
		$this->assertNull($result['importJobId']);
	}

	public function testAFailedImportIsLoggedAndReportedWithItsMessage(): void {
		$this->importer->method('importApp')->willThrowException(new RuntimeException('schema clash'));
		$this->logger->expects($this->once())->method('warning');

		$result = $this->fileImport->importFile(appId: 'larpinq', descriptor: ['file' => 'f.json', 'data' => []]);

		$this->assertFalse($result['success']);
		$this->assertSame('schema clash', $result['message']);
		$this->assertNull($result['importJobId']);
	}

	public function testADescriptorWithoutAVersionCountsAsTheFirstRelease(): void {
		$this->assertSame('0.0.1', $this->fileImport->versionOf(descriptor: ['data' => []]));
		$this->assertSame('3.0.0', $this->fileImport->versionOf(descriptor: ['data' => ['info' => ['version' => '3.0.0']]]));
	}

	public function testForcedOrFailureHandsBackTheImportResult(): void {
		$this->importer->method('importApp')->willReturn(['importJobId' => 'job-3', 'objects' => [1, 2]]);

		$attempt = $this->fileImport->forcedOrFailure(configId: 'larpinq.mock', descriptor: ['file' => 'f.json', 'data' => []]);

		$this->assertSame(['result' => ['importJobId' => 'job-3', 'objects' => [1, 2]]], $attempt);
	}

	public function testForcedOrFailureReportsAThrownImportAsAFailure(): void {
		$this->importer->method('importApp')->willThrowException(new RuntimeException('schema clash'));
		$this->logger->expects($this->once())->method('warning');

		$attempt = $this->fileImport->forcedOrFailure(configId: 'larpinq.mock', descriptor: ['file' => 'f.json', 'data' => []]);

		$this->assertSame(['failure' => ['outcome' => 'failed', 'reason' => 'schema clash']], $attempt);
	}
}
