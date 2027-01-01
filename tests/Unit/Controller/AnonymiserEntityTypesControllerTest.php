<?php

/**
 * Tests for AnonymiserEntityTypesController: OpenAnonymiser's entity types passed through.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use Exception;
use OCA\OpenRegister\Controller\AnonymiserEntityTypesController;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionHandler;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The listing answers the handler's types, or 503 when there are none.
 */
#[CoversClass(\OCA\OpenRegister\Controller\AnonymiserEntityTypesController::class)]
#[UsesClass(\OCA\OpenRegister\Middleware\Support\ApiPathAliases::class)]
#[UsesClass(\OCA\OpenRegister\Middleware\Support\StandardProtocolPaths::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class AnonymiserEntityTypesControllerTest extends TestCase {

	/**
	 * Build the controller around a handler.
	 *
	 * @param EntityRecognitionHandler $handler The handler.
	 *
	 * @return AnonymiserEntityTypesController
	 */
	private function controller(EntityRecognitionHandler $handler): AnonymiserEntityTypesController {
		return new AnonymiserEntityTypesController($this->createMock(IRequest::class), $handler);
	}//end controller()

	/**
	 * The listed types are passed through with status 200.
	 *
	 * @return void
	 */
	public function testTheListedTypesArePassedThrough(): void {
		$handler = $this->createMock(EntityRecognitionHandler::class);
		$handler->expects($this->once())->method('listOpenAnonymiserEntityTypes')->willReturn(['PERSON', 'EMAIL']);

		$response = $this->controller($handler)->index();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['entityTypes' => ['PERSON', 'EMAIL']], $response->getData());
		$this->assertSame('openregister', $this->readAppName($response));
	}//end testTheListedTypesArePassedThrough()

	/**
	 * No list answers 503.
	 *
	 * @return void
	 */
	public function testNoListAnswersServiceUnavailable(): void {
		$handler = $this->createMock(EntityRecognitionHandler::class);
		$handler->method('listOpenAnonymiserEntityTypes')->willReturn(null);

		$response = $this->controller($handler)->index();

		$this->assertSame(Http::STATUS_SERVICE_UNAVAILABLE, $response->getStatus());
		$this->assertSame(['error' => 'OpenAnonymiser did not list its entity types.'], $response->getData());
	}//end testNoListAnswersServiceUnavailable()

	/**
	 * A failing backend answers 503 instead of throwing.
	 *
	 * @return void
	 */
	public function testAFailingBackendAnswersServiceUnavailable(): void {
		$handler = $this->createMock(EntityRecognitionHandler::class);
		$handler->method('listOpenAnonymiserEntityTypes')->willThrowException(new Exception('down'));

		$response = $this->controller($handler)->index();

		$this->assertSame(Http::STATUS_SERVICE_UNAVAILABLE, $response->getStatus());
		$this->assertArrayHasKey('error', $response->getData());
	}//end testAFailingBackendAnswersServiceUnavailable()

	/**
	 * The controller is registered under the app id.
	 *
	 * @param object $response Unused; keeps the helper's call site readable.
	 *
	 * @return string
	 */
	private function readAppName(object $response): string {
		unset($response);
		$controller = $this->controller($this->createMock(EntityRecognitionHandler::class));
		$property = new \ReflectionProperty(\OCP\AppFramework\Controller::class, 'appName');

		return (string)$property->getValue($controller);
	}//end readAppName()
}//end class
