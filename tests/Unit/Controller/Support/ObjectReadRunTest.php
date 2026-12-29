<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use Error;
use Exception;
use OCA\OpenRegister\Controller\Support\ObjectReadControllers;
use OCA\OpenRegister\Controller\Support\ObjectReadResult;
use OCA\OpenRegister\Controller\Support\ObjectReadRun;
use OCA\OpenRegister\Kernel\Contracts\ControllerMiddlewareReplayInterface;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Pins one batched read's run: the index() answer, an exception through
 * afterException(), a response through afterController(), and the logged 500
 * for whatever no middleware turns into a response.
 *
 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
 */
final class ObjectReadRunTest extends TestCase {

	/** @var list<array{string, string}> */
	private array $answered = [];

	private ?\Throwable $throw = null;

	private Response $response;

	private ControllerMiddlewareReplayInterface&MockObject $replay;

	private LoggerInterface&MockObject $logger;

	private Controller $controller;

	protected function setUp(): void {
		parent::setUp();
		$this->answered   = [];
		$this->throw      = null;
		$this->response   = new JSONResponse(['results' => ['a']]);
		$this->replay     = $this->createMock(ControllerMiddlewareReplayInterface::class);
		$this->logger     = $this->createMock(LoggerInterface::class);
		$this->controller = new class('openregister', $this->createMock(IRequest::class)) extends Controller {
		};
	}

	private function runner(): ObjectReadRun {
		$controllers = new ObjectReadControllers(
			container: $this->createMock(ContainerInterface::class),
			index: function (Controller $controller, string $register, string $schema): Response {
				$this->answered[] = [$register, $schema];
				if ($this->throw !== null) {
					throw $this->throw;
				}
				return $this->response;
			}
		);

		return new ObjectReadRun(controllers: $controllers, replay: $this->replay, results: new ObjectReadResult(logger: $this->logger));
	}

	public function testRunAnswersWithIndexForTheNamedRegisterAndSchema(): void {
		$this->replay->expects($this->never())->method('afterException');

		$response = $this->runner()->run(controller: $this->controller, table: new RegisterSchemaRef(register: 5, schema: 'person'));

		$this->assertSame($this->response, $response);
		$this->assertSame([['5', 'person']], $this->answered);
	}

	public function testAnExceptionBecomesTheResponseAMiddlewareMakesOfIt(): void {
		$this->throw = new RuntimeException('not allowed');
		$refusal     = new JSONResponse(['message' => 'refused'], 403);
		$this->replay->expects($this->once())->method('afterException')
			->with($this->controller, 'index', $this->throw)
			->willReturn($refusal);
		$this->logger->expects($this->never())->method('error');

		$this->assertSame($refusal, $this->runner()->run(controller: $this->controller, table: new RegisterSchemaRef(register: 'r', schema: 's')));
	}

	public function testAnExceptionNoMiddlewareAnswersIsALogged500(): void {
		$this->throw = new RuntimeException('boom');
		$this->replay->method('afterException')->willReturn(null);
		$this->logger->expects($this->once())->method('error')->with('[ObjectReadBatch] A batched list read failed: boom');

		$response = $this->runner()->run(controller: $this->controller, table: new RegisterSchemaRef(register: 'r', schema: 's'));

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => 'The read could not be answered'], $response->getData());
	}

	public function testAMiddlewareThatThrowsOnTheExceptionIsALogged500(): void {
		$this->throw = new RuntimeException('first');
		$this->replay->method('afterException')->willThrowException(new Exception('rethrown'));
		$this->logger->expects($this->once())->method('error')->with('[ObjectReadBatch] A batched list read failed: rethrown');

		$this->assertSame(500, $this->runner()->run(controller: $this->controller, table: new RegisterSchemaRef(register: 'r', schema: 's'))->getStatus());
	}

	public function testAnErrorSkipsTheMiddlewaresAndIsALogged500(): void {
		$this->throw = new Error('fatal');
		$this->replay->expects($this->never())->method('afterException');
		$this->logger->expects($this->once())->method('error')->with('[ObjectReadBatch] A batched list read failed: fatal');

		$this->assertSame(500, $this->runner()->run(controller: $this->controller, table: new RegisterSchemaRef(register: 'r', schema: 's'))->getStatus());
	}

	public function testShapedHandsTheResponseThroughAfterController(): void {
		$redacted = new JSONResponse(['results' => []]);
		$this->replay->expects($this->once())->method('afterController')
			->with($this->controller, 'index', $this->response)
			->willReturn($redacted);

		$this->assertSame($redacted, $this->runner()->shaped(controller: $this->controller, response: $this->response));
	}

	public function testAnAfterControllerThatThrowsIsALogged500(): void {
		$this->replay->method('afterController')->willThrowException(new RuntimeException('middleware broke'));
		$this->logger->expects($this->once())->method('error')->with('[ObjectReadBatch] A batched list read failed: middleware broke');

		$this->assertSame(500, $this->runner()->shaped(controller: $this->controller, response: $this->response)->getStatus());
	}
}
