<?php

/**
 * Unit tests for the Dolphin and Presidio connection tests of
 * FileSettingsController when the health check itself throws: the caller gets
 * a 500 with the failure's message, never an uncaught exception, and no
 * capabilities lookup follows.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Settings;

use OCA\OpenRegister\Files\Controller\Settings\FileSettingsController;
use OCA\OpenRegister\Files\Controller\Support\FileSettingsControllerServices;
use OCA\OpenRegister\Service\SettingsService;
use OCA\OpenRegister\Tests\Support\FunctionShadow;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Files\Controller\Settings\FileSettingsController::class)]
#[UsesClass(\OCA\OpenRegister\Files\Controller\Support\FileSettingsControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Files\Controller\Support\ServiceHealthProbe::class)]
#[UsesClass(\OCA\OpenRegister\Tests\Support\FunctionShadow::class)]
final class FileSettingsControllerHealthCheckFailureTest extends TestCase {

	/**
	 * The URLs the health check tried to open.
	 *
	 * @var string[]
	 */
	private array $opened = [];

	private FileSettingsController $controller;

	protected function setUp(): void {
		parent::setUp();
		$this->opened = [];
		FunctionShadow::override(
			'curl_init',
			function (array $args): never {
				$this->opened[] = (string) ($args[0] ?? '');
				throw new \RuntimeException('resolver unavailable');
			}
		);
		$this->controller = new FileSettingsController(
			$this->createMock(IRequest::class),
			new FileSettingsControllerServices(
				$this->createMock(ContainerInterface::class),
				$this->createMock(SettingsService::class),
				$this->createMock(LoggerInterface::class)
			)
		);
	}//end setUp()

	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();
	}//end tearDown()

	public function testAFailingDolphinHealthCheckAnswers500WithItsMessage(): void {
		$response = $this->controller->testDolphinConnection(apiEndpoint: 'https://dolphin.example', apiKey: 'k');

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['success' => false, 'error' => 'resolver unavailable'], $response->getData());
		$this->assertSame(['https://dolphin.example/health'], $this->opened);
	}

	public function testAFailingPresidioHealthCheckAnswers500AndAsksNoCapabilities(): void {
		$response = $this->controller->testPresidioConnection(apiEndpoint: 'https://presidio.example');

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['success' => false, 'error' => 'resolver unavailable'], $response->getData());
		$this->assertSame(['https://presidio.example/health'], $this->opened, 'no capabilities lookup after a failed check');
	}
}//end class
