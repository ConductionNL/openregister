<?php

/**
 * The edges of PortalPropertyMiddleware: answers it cannot filter and schemas it cannot read.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Middleware
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Middleware;

use OCA\OpenRegister\Controller\ObjectsController;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\PortalPropertyRefusedException;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Middleware\PortalPropertyMiddleware;
use OCA\OpenRegister\Middleware\Support\PortalRouteValues;
use OCA\OpenRegister\Service\Schemas\PortalPropertyPolicy;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * What the middleware cannot filter it passes on; a schema it cannot read leaves only the envelope.
 */
class PortalPropertyMiddlewareEdgesTest extends TestCase {
	private const CASE = ['id' => 'case-1', 'subject' => 'Bin not collected', 'phone' => '0612345678', '@self' => ['id' => 'case-1']];

	private ObjectOperationsInterface $objects;

	protected function setUp(): void {
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
	}

	private function middleware(array $params = [], ?SchemaMapperInterface $schemas = null): PortalPropertyMiddleware {
		$params += ['register' => 'gemeente', 'schema' => 'case'];
		$request = $this->createMock(IRequest::class);
		$request->method('getHeader')->willReturnCallback(static fn (string $name): string => (['X-Portal-Subject' => 'assertion'][$name] ?? ''));
		$request->method('getParam')->willReturnCallback(static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default));
		$request->method('getParams')->willReturn($params);

		if ($schemas === null) {
			$schema = new Schema();
			$schema->setProperties(['subject' => ['type' => 'string', 'portal' => 'read'], 'phone' => ['type' => 'string', 'portal' => 'edit']]);
			$schemas = $this->createMock(SchemaMapperInterface::class);
			$schemas->method('find')->willReturn($schema);
		}

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($this->objects);

		return new PortalPropertyMiddleware(
			request: $request,
			route: new PortalRouteValues(request: $request, schemas: $schemas, container: $container),
			policy: new PortalPropertyPolicy()
		);
	}

	public function testAnAnswerThatIsNotAnArrayOrAListWithoutResultsIsPassedOn(): void {
		$controller = $this->createMock(ObjectsController::class);

		$text = new JSONResponse('plain text');
		$this->assertSame('plain text', $this->middleware()->afterController($controller, 'show', $text)->getData());

		$page = ['total' => 0, 'results' => 'none', 'internalNote' => 'kept'];
		$this->assertSame($page, $this->middleware()->afterController($controller, 'index', new JSONResponse($page))->getData());
	}

	public function testASchemaThatCannotBeNamedOrFoundLeavesOnlyTheEnvelope(): void {
		$controller = $this->createMock(ObjectsController::class);
		$envelope   = ['id' => 'case-1', '@self' => ['id' => 'case-1']];

		// Counted, not expects(never()): the middleware's own catch would swallow that failure.
		$lookups = 0;
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturnCallback(
			function () use (&$lookups): Schema {
				$lookups++;
				return new Schema();
			}
		);
		$this->assertSame(
			$envelope,
			$this->middleware(params: ['schema' => ['case']], schemas: $schemas)->afterController($controller, 'show', new JSONResponse(self::CASE))->getData()
		);
		$this->assertSame(0, $lookups, 'a schema parameter that is not a string or number is not looked up');

		$missing = $this->createMock(SchemaMapperInterface::class);
		$missing->method('find')->willThrowException(new DoesNotExistException('gone'));
		$this->assertSame(
			$envelope,
			$this->middleware(schemas: $missing)->afterController($controller, 'show', new JSONResponse(self::CASE))->getData()
		);

		$this->assertSame(
			['id' => 'case-1', 'subject' => 'Bin not collected', 'phone' => '0612345678', '@self' => ['id' => 'case-1']],
			$this->middleware(params: ['schema' => 7])->afterController($controller, 'show', new JSONResponse(self::CASE))->getData(),
			'a numeric schema id is looked up'
		);
	}

	public function testAWriteToAnIdThatHoldsNoObjectIsJudgedAsACreate(): void {
		$this->objects->method('getObject')->willReturn(null);

		$this->expectException(PortalPropertyRefusedException::class);
		$this->middleware(params: ['id' => 'case-1', 'subject' => 'Bin not collected'])
			->beforeController(controller: $this->createMock(ObjectsController::class), methodName: 'patch');
	}
}
