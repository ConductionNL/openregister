<?php

/**
 * Unit tests for FileSettingsEndpoints.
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

use Exception;
use OCA\OpenRegister\Exception\UnknownPatternSetException;
use OCA\OpenRegister\Files\Controller\Support\FileSettingsControllerServices;
use OCA\OpenRegister\Files\Controller\Support\FileSettingsEndpoints;
use OCA\OpenRegister\Kernel\Contracts\AppSettingsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\DocumentStoreInterface;
use OCA\OpenRegister\Service\File\MalwareScanGate;
use OCA\OpenRegister\Service\File\MalwareScanState;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for FileSettingsEndpoints: the settings read with its optional parts, and the update's statuses.
 */
class FileSettingsEndpointsTest extends TestCase {

	/**
	 * The settings service.
	 *
	 * @var AppSettingsInterface&MockObject
	 */
	private AppSettingsInterface&MockObject $settings;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Mock the settings service and the logger.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->settings = $this->createMock(AppSettingsInterface::class);
		$this->logger   = $this->createMock(LoggerInterface::class);
	}

	/**
	 * The endpoints over these optional services.
	 *
	 * @param DocumentStoreInterface|null $store   The document store.
	 * @param MalwareScanState|null       $malware The malware-scan state.
	 *
	 * @return FileSettingsEndpoints
	 */
	private function endpoints(?DocumentStoreInterface $store=null, ?MalwareScanState $malware=null): FileSettingsEndpoints {
		return new FileSettingsEndpoints(
			services: new FileSettingsControllerServices(
				container: $this->createMock(ContainerInterface::class),
				settingsService: $this->settings,
				logger: $this->logger,
				documentStore: $store,
				malwareScanState: $malware
			)
		);
	}

	/**
	 * Without a document store or malware state, read answers the stored settings only.
	 *
	 * @return void
	 */
	public function testReadAnswersTheStoredSettings(): void {
		$this->settings->method('getFileSettingsOnly')->willReturn(['provider' => 'tika']);
		$response = $this->endpoints()->read();
		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['provider' => 'tika'], $response->getData());
	}

	/**
	 * With both optional services, read adds the document store's description and the malware-scan state.
	 *
	 * @return void
	 */
	public function testReadAddsTheDocumentStoreAndTheMalwareState(): void {
		$this->settings->method('getFileSettingsOnly')->willReturn(['provider' => 'tika']);
		$store = $this->createMock(DocumentStoreInterface::class);
		$store->method('describe')->willReturn(['backend' => 's3']);
		$malware = $this->createMock(MalwareScanState::class);
		$malware->method('state')->willReturn(['available' => true]);

		$data = $this->endpoints($store, $malware)->read()->getData();

		$this->assertSame(['backend' => 's3'], $data['documentStore']);
		$this->assertSame(['available' => true], $data[MalwareScanGate::METADATA_KEY]);
		$this->assertSame('tika', $data['provider']);
	}

	/**
	 * A document store that cannot describe itself is logged and reported as null, and read still succeeds.
	 *
	 * @return void
	 */
	public function testAnUndescribableDocumentStoreIsNull(): void {
		$this->settings->method('getFileSettingsOnly')->willReturn([]);
		$store = $this->createMock(DocumentStoreInterface::class);
		$store->method('describe')->willThrowException(new RuntimeException('bucket gone'));
		$this->logger->expects($this->once())->method('warning')
			->with($this->stringContains('cannot be described'), ['error' => 'bucket gone']);

		$response = $this->endpoints($store)->read();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['documentStore' => null], $response->getData());
	}

	/**
	 * A failing settings read is a 500 with the error.
	 *
	 * @return void
	 */
	public function testAFailingReadIsAServerError(): void {
		$this->settings->method('getFileSettingsOnly')->willThrowException(new Exception('no config'));
		$response = $this->endpoints()->read();
		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => 'no config'], $response->getData());
	}

	/**
	 * An update stores selected option objects by their id and answers the saved result.
	 *
	 * @return void
	 */
	public function testUpdateStoresSelectedOptionsByTheirId(): void {
		$this->settings->expects($this->once())->method('updateFileSettingsOnly')
			->with(['provider' => 'tika', 'chunkingStrategy' => null, 'maxSize' => 10])
			->willReturn(['saved' => true]);

		$response = $this->endpoints()->update(
			['provider' => ['id' => 'tika', 'label' => 'Tika'], 'chunkingStrategy' => ['label' => 'none'], 'maxSize' => 10]
		);

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(
			['success' => true, 'message' => 'File settings updated successfully', 'data' => ['saved' => true]],
			$response->getData()
		);
	}

	/**
	 * Plain option values are passed through unchanged.
	 *
	 * @return void
	 */
	public function testUpdatePassesPlainValuesThrough(): void {
		$this->settings->expects($this->once())->method('updateFileSettingsOnly')
			->with(['provider' => 'tika', 'chunkingStrategy' => 'fixed'])->willReturn([]);
		$this->endpoints()->update(['provider' => 'tika', 'chunkingStrategy' => 'fixed']);
	}

	/**
	 * A rejected setting value is the client's mistake: 400.
	 *
	 * @return void
	 */
	public function testARejectedValueIsABadRequest(): void {
		$this->settings->method('updateFileSettingsOnly')->willThrowException(new UnknownPatternSetException('Unknown pattern set "xx"'));
		$response = $this->endpoints()->update([]);
		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['success' => false, 'error' => 'Unknown pattern set "xx"'], $response->getData());
	}

	/**
	 * Any other failure is a 500.
	 *
	 * @return void
	 */
	public function testAnyOtherFailureIsAServerError(): void {
		$this->settings->method('updateFileSettingsOnly')->willThrowException(new RuntimeException('db down'));
		$response = $this->endpoints()->update([]);
		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['success' => false, 'error' => 'db down'], $response->getData());
	}
}
