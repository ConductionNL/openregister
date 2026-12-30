<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Middleware;

use OCA\OpenRegister\Controller\ContextsController;
use OCA\OpenRegister\Controller\ObjectsController;
use OCA\OpenRegister\Controller\SchemasController;
use OCA\OpenRegister\Middleware\ShapesGraphLinkMiddleware;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * Object and context responses name the schema's shapes document (REQ-SHX-002).
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
 */
#[CoversClass(ShapesGraphLinkMiddleware::class)]
#[CoversClass(ObjectsController::class)]
#[CoversClass(ContextsController::class)]
final class ShapesGraphLinkMiddlewareTest extends TestCase {
	private const SHAPES = '/index.php/apps/openregister/api/shapes/personen/persoon';

	/** @var array<string, mixed> */
	private array $params = ['register' => 'personen', 'schema' => 'persoon'];

	private function middleware(): ShapesGraphLinkMiddleware {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(fn (string $key): mixed => ($this->params[$key] ?? null));
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('linkToRoute')->willReturnCallback(
			static fn (string $route, array $parameters): string => ($route === 'openregister.shapes.show')
				? '/index.php/apps/openregister/api/shapes/'.$parameters['register'].'/'.$parameters['schema']
				: 'wrong route'
		);

		return new ShapesGraphLinkMiddleware(request: $request, urls: $urls);
	}//end middleware()

	/**
	 * @return array<string, string>
	 */
	private static function headersOf(Response $response): array {
		return (new ReflectionProperty(Response::class, 'headers'))->getValue($response);
	}//end headersOf()

	public function testObjectReadListAndContextCarryTheShapesLink(): void {
		$expected = '<'.self::SHAPES.'>; rel="http://www.w3.org/ns/shacl#shapesGraph"';
		$cases    = [
			[$this->createPartialMock(ObjectsController::class, []), 'show'],
			[$this->createPartialMock(ObjectsController::class, []), 'index'],
			[$this->createPartialMock(ContextsController::class, []), 'schema'],
		];
		foreach ($cases as [$controller, $method]) {
			$response = $this->middleware()->afterController($controller, $method, new DataResponse([]));

			$this->assertSame($expected, self::headersOf($response)['Link'] ?? null, $method);
		}
	}//end testObjectReadListAndContextCarryTheShapesLink()

	public function testOtherActionsFailuresAndMissingParametersCarryNoLink(): void {
		$objects = $this->createPartialMock(ObjectsController::class, []);
		$cases   = [
			[$objects, 'update', new DataResponse([])],
			[$this->createPartialMock(ContextsController::class, []), 'register', new DataResponse([])],
			[$this->createMock(SchemasController::class), 'show', new DataResponse([])],
			[$objects, 'show', new DataResponse([], Http::STATUS_NOT_FOUND)],
		];
		foreach ($cases as [$controller, $method, $response]) {
			$this->assertArrayNotHasKey('Link', self::headersOf($this->middleware()->afterController($controller, $method, $response)));
		}

		$this->params = ['register' => 'personen'];
		$response     = $this->middleware()->afterController($objects, 'show', new DataResponse([]));
		$this->assertArrayNotHasKey('Link', self::headersOf($response));
	}//end testOtherActionsFailuresAndMissingParametersCarryNoLink()

	public function testALinkTheResponseAlreadyCarriesIsKept(): void {
		$response = new class([]) extends DataResponse {
			public function getHeaders(): array {
				return ['Link' => '</next>; rel="next"'];
			}
		};

		$this->middleware()->afterController($this->createPartialMock(ObjectsController::class, []), 'index', $response);

		$this->assertSame(
			'</next>; rel="next", <'.self::SHAPES.'>; rel="http://www.w3.org/ns/shacl#shapesGraph"',
			self::headersOf($response)['Link']
		);
	}//end testALinkTheResponseAlreadyCarriesIsKept()
}//end class
