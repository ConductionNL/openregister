<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Middleware\Support;

use Exception;
use OCA\OpenRegister\Middleware\MiddlewareWiring;
use OCA\OpenRegister\Middleware\PortalPropertyMiddleware;
use OCA\OpenRegister\Middleware\RequestMetricsMiddleware;
use OCA\OpenRegister\Middleware\Support\MiddlewareReplay;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Middleware;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * Pins the dispatcher's after-action steps as MiddlewareReplay replays them:
 * the wiring's order, reverse order for both steps, a throw hands on, the
 * transport recorders left out, and the portal header keeping actions out.
 *
 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
 */
final class MiddlewareReplayTest extends TestCase {

	/** @var list<string> */
	private array $calls = [];

	/** @var array<class-string, Middleware> */
	private array $answering = [];

	private function replay(): MiddlewareReplay {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(function (string $class): Middleware {
			if (isset($this->answering[$class]) === true) {
				return $this->answering[$class];
			}
			$calls = &$this->calls;
			$name  = substr((string)strrchr($class, '\\'), 1);
			return new class($name, $calls) extends Middleware {
				public function __construct(private string $name, private array &$calls) {
				}

				public function afterController($controller, $methodName, Response $response): Response {
					$this->calls[] = $this->name;
					$response->addHeader('X-Seen-' . count($this->calls), $this->name);
					return $response;
				}

				public function afterException($controller, $methodName, Exception $exception): Response {
					$this->calls[] = $this->name;
					throw $exception;
				}
			};
		});

		return new MiddlewareReplay(container: $container);
	}

	private function controller(): Controller {
		return new class('openregister', $this->createMock(IRequest::class)) extends Controller {
		};
	}

	private static function short(string $class): string {
		return substr((string)strrchr($class, '\\'), 1);
	}

	public function testTheOrderIsTheWiringsOrder(): void {
		$registered = [];
		$context    = $this->createMock(IRegistrationContext::class);
		$context->method('registerMiddleware')->willReturnCallback(static function (string $class) use (&$registered): void {
			$registered[] = ltrim($class, '\\');
		});

		MiddlewareWiring::register(context: $context);

		$this->assertSame($registered, MiddlewareReplay::MIDDLEWARE_ORDER);
	}

	public function testTheRecordersAreLeftOut(): void {
		$this->assertContains(RequestMetricsMiddleware::class, MiddlewareReplay::TRANSPORT_RECORDERS);
		foreach (MiddlewareReplay::TRANSPORT_RECORDERS as $recorder) {
			$this->assertContains($recorder, MiddlewareReplay::MIDDLEWARE_ORDER);
			$this->assertNotContains($recorder, MiddlewareReplay::replayed());
		}
		$this->assertCount(count(MiddlewareReplay::MIDDLEWARE_ORDER) - count(MiddlewareReplay::TRANSPORT_RECORDERS), MiddlewareReplay::replayed());
	}

	public function testAResponseGoesThroughEveryReplayedMiddlewareInReverseOrder(): void {
		$response = $this->replay()->afterController(controller: $this->controller(), methodName: 'index', response: new JSONResponse([]));

		$this->assertSame(array_map(self::short(...), array_reverse(MiddlewareReplay::replayed())), $this->calls);
		$this->assertSame('AnonymousEnvelopeMiddleware', $response->getHeaders()['X-Seen-1']);
	}

	public function testTheFirstMiddlewareThatAnswersAnExceptionWins(): void {
		$this->answering[PortalPropertyMiddleware::class] = new class extends Middleware {
			public function afterException($controller, $methodName, Exception $exception): Response {
				return new JSONResponse(['error' => $exception->getMessage()], 403);
			}
		};

		$response = $this->replay()->afterException(controller: $this->controller(), methodName: 'index', exception: new RuntimeException('refused'));

		$this->assertSame(403, $response->getStatus());
		$later = array_slice(MiddlewareReplay::replayed(), array_search(PortalPropertyMiddleware::class, MiddlewareReplay::replayed(), true) + 1);
		$this->assertSame(array_map(self::short(...), array_reverse($later)), $this->calls);
	}

	public function testAHandedOnExceptionReachesTheNextMiddleware(): void {
		$seen = null;
		$this->answering[\OCA\OpenRegister\Middleware\RelatedRowFilterMiddleware::class] = new class extends Middleware {
			public function afterException($controller, $methodName, Exception $exception): Response {
				throw new RuntimeException('translated');
			}
		};
		$this->answering[\OCA\OpenRegister\Middleware\ProblemDetailsMiddleware::class] = new class($seen) extends Middleware {
			public function __construct(private mixed &$seen) {
			}

			public function afterException($controller, $methodName, Exception $exception): Response {
				$this->seen = $exception->getMessage();
				return new JSONResponse([], 400);
			}
		};

		$this->replay()->afterException(controller: $this->controller(), methodName: 'index', exception: new RuntimeException('original'));

		$this->assertSame('translated', $seen);
	}

	public function testAnUnansweredExceptionGivesNull(): void {
		$this->assertNull($this->replay()->afterException(controller: $this->controller(), methodName: 'index', exception: new RuntimeException('x')));
	}

	public function testThePortalHeaderKeepsInnerActionsOut(): void {
		$with = $this->createMock(IRequest::class);
		$with->method('getHeader')->willReturnCallback(static fn (string $name): string => $name === PortalPropertyMiddleware::HEADER ? 'subject' : '');
		$without = $this->createMock(IRequest::class);
		$without->method('getHeader')->willReturn('  ');

		$this->assertSame(PortalPropertyMiddleware::HEADER, $this->replay()->refusesInnerActions(request: $with));
		$this->assertNull($this->replay()->refusesInnerActions(request: $without));
	}
}
