<?php

/**
 * The object write routes answer a write validator's refusal with 422 and its entries (REQ-SHV-017).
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
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md#requirement-the-validator-is-an-adapter-of-the-magic-engines-write-path-req-shv-017
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers and mock builders use positional args.
use OCA\OpenRegister\Controller\ObjectsController;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Exception\WriteValidationException;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\ExportService;
use OCA\OpenRegister\Service\ImportService;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\ObjectsControllerFactory;
use OCP\App\IAppManager;
use OCP\AppFramework\Http\JSONResponse;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * Drives the shared write refusal mapping directly.
 *
 * @covers \OCA\OpenRegister\Controller\ObjectsController
 * @covers \OCA\OpenRegister\Exception\WriteValidationException
 */
class ObjectsControllerWriteValidationRefusalTest extends TestCase {

	/**
	 * A refusal answers 422 with message, error and every validator's entries.
	 *
	 * @return void
	 */
	public function testAValidatorRefusalAnswers422WithItsEntries(): void {
		$entries = [
			['property' => 'telefoon', 'keyword' => 'sh:minCount', 'message' => 'Telefoon is missing.'],
			['property' => 'name', 'keyword' => 'test:forbidden', 'message' => 'Not this name.'],
		];

		$response = $this->writeRefusal(new WriteValidationException(error: 'test_violation', entries: $entries));

		self::assertSame(422, $response->getStatus());
		self::assertSame(
			['message' => 'Telefoon is missing.', 'error' => 'test_violation', 'errors' => $entries],
			$response->getData()
		);
	}//end testAValidatorRefusalAnswers422WithItsEntries()

	/**
	 * An exception that carries no body of its own is not answered by this mapping.
	 *
	 * @return void
	 */
	public function testAnOrdinaryExceptionIsNotAnsweredHere(): void {
		$method = new ReflectionMethod(ObjectsController::class, 'writeRefusal');

		self::assertNull($method->invoke($this->controller(), new \RuntimeException('boom'), $this->createMock(ObjectOperationsInterface::class)));
	}//end testAnOrdinaryExceptionIsNotAnsweredHere()

	/**
	 * The controller's answer to a write refusal.
	 *
	 * @param WriteValidationException $exception The refusal.
	 *
	 * @return JSONResponse The answer.
	 */
	private function writeRefusal(WriteValidationException $exception): JSONResponse {
		$method   = new ReflectionMethod(ObjectsController::class, 'writeRefusal');
		$response = $method->invoke($this->controller(), $exception, $this->createMock(ObjectOperationsInterface::class));
		self::assertInstanceOf(JSONResponse::class, $response);

		return $response;
	}//end writeRefusal()

	/**
	 * A controller over doubles.
	 *
	 * @return ObjectsController The controller.
	 */
	private function controller(): ObjectsController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn([]);

		return ObjectsControllerFactory::create(
			'openregister',
			$request,
			$this->createMock(IAppConfig::class),
			$this->createMock(IAppManager::class),
			$this->createMock(ContainerInterface::class),
			$this->createMock(RegisterMapper::class),
			$this->createMock(SchemaMapper::class),
			$this->createMock(AuditTrailMapper::class),
			$this->createMock(ObjectService::class),
			$this->createMock(IUserSession::class),
			$this->createMock(IGroupManager::class),
			$this->createMock(ExportService::class),
			$this->createMock(ImportService::class),
			$this->createMock(IEventDispatcher::class),
			$this->createMock(LoggerInterface::class)
		);
	}//end controller()
}//end class
