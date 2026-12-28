<?php

/**
 * The OpenAnonymiser connection test: an ExApp that answers, and a backend that cannot be built.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files\Controller\Settings
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Controller\Settings;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Exception;
use OCA\OpenRegister\Files\Controller\Settings\FileSettingsController;
use OCA\OpenRegister\Files\Controller\Support\FileSettingsControllerServices;
use OCA\OpenRegister\Service\Anonymisation\AnonymisationBackendServiceInterface;
use OCA\OpenRegister\Service\Anonymisation\BackendMethodsInterface;
use OCA\OpenRegister\Service\Anonymisation\ProbeResult;
use OCA\OpenRegister\Service\SettingsService;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The two answers of testOpenAnonymiserConnection the not-installed case leaves.
 *
 */
#[CoversClass(\OCA\OpenRegister\Files\Controller\Settings\FileSettingsController::class)]
#[UsesClass(\OCA\OpenRegister\Files\Controller\Support\FileSettingsControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\ProbeResult::class)]
class FileSettingsControllerOpenAnonymiserTest extends TestCase {

	/**
	 * The container the controller resolves the backend service from.
	 *
	 * @var ContainerInterface&MockObject
	 */
	private ContainerInterface $container;

	/**
	 * The controller under test.
	 *
	 * @var FileSettingsController
	 */
	private FileSettingsController $controller;

	/**
	 * Set up the controller over a container double.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->container  = $this->createMock(ContainerInterface::class);
		$this->controller = new FileSettingsController(
			$this->createMock(IRequest::class),
			new FileSettingsControllerServices(
				$this->container,
				$this->createMock(SettingsService::class),
				$this->createMock(LoggerInterface::class)
			)
		);
	}//end setUp()

	/**
	 * A reachable ExApp is reported as detected, whatever endpoint the caller typed.
	 *
	 * @return void
	 */
	public function testAReachableExAppIsDetected(): void {
		$backend = $this->createMock(AnonymisationBackendServiceInterface::class);
		$backend->expects($this->once())->method('testConnection')
			->with(BackendMethodsInterface::METHOD_OPENANONYMISER)
			->willReturn(new ProbeResult(reachable: true, latencyMs: 12, error: null, probedAt: '2026-12-07T13:00:00+00:00'));
		$this->container->method('get')->with(AnonymisationBackendServiceInterface::class)->willReturn($backend);

		$response = $this->controller->testOpenAnonymiserConnection('https://ignored.example');

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['success' => true, 'message' => 'OpenAnonymiser ExApp detected via AppAPI'], $response->getData());
	}//end testAReachableExAppIsDetected()

	/**
	 * An unreachable ExApp without its own reason gets the generic one.
	 *
	 * @return void
	 */
	public function testAnUnreachableExAppWithoutAReasonGetsTheGenericOne(): void {
		$backend = $this->createMock(AnonymisationBackendServiceInterface::class);
		$backend->method('testConnection')
			->willReturn(new ProbeResult(reachable: false, latencyMs: null, error: null, probedAt: '2026-12-07T13:00:00+00:00'));
		$this->container->method('get')->willReturn($backend);

		$this->assertSame(
			['success' => false, 'error' => 'OpenAnonymiser ExApp not available'],
			$this->controller->testOpenAnonymiserConnection()->getData()
		);
	}//end testAnUnreachableExAppWithoutAReasonGetsTheGenericOne()

	/**
	 * A backend that cannot be built answers the error, not a 200.
	 *
	 * @return void
	 */
	public function testABackendThatCannotBeBuiltAnswersTheError(): void {
		$this->container->method('get')->willThrowException(new Exception('AppAPI is not enabled'));

		$response = $this->controller->testOpenAnonymiserConnection();

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['success' => false, 'error' => 'AppAPI is not enabled'], $response->getData());
	}//end testABackendThatCannotBeBuiltAnswersTheError()
}//end class
