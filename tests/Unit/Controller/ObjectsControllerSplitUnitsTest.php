<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\ObjectsController;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * The helpers split out of merge() and moveToRequestedTarget() keep their answers.
 */
#[CoversClass(\OCA\OpenRegister\Controller\ObjectsController::class)]
class ObjectsControllerSplitUnitsTest extends TestCase {

	private static function mergeFailure(\Exception $exception): JSONResponse {
		$method = new ReflectionMethod(ObjectsController::class, 'mergeFailure');
		return $method->invoke(null, $exception);
	}

	public function testMissingObjectAnswers404(): void {
		$response = self::mergeFailure(new DoesNotExistException('gone'));

		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['error' => 'Object not found'], $response->getData());
	}

	public function testBadRequestAnswers400WithItsMessage(): void {
		$response = self::mergeFailure(new \InvalidArgumentException('Target object ID is required'));

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['error' => 'Target object ID is required'], $response->getData());
	}

	public function testAnyOtherFailureAnswers500WithoutItsMessage(): void {
		$response = self::mergeFailure(new \RuntimeException('database password in here'));

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => 'Internal server error'], $response->getData());
	}

	/**
	 * @param array<string, string> $params The request parameters.
	 *
	 * @return array{0: string, 1: string}|null
	 */
	private function requestedMoveTarget(array $params): ?array {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => $params[$key] ?? $default
		);

		$reflection = new ReflectionClass(ObjectsController::class);
		$controller = $reflection->newInstanceWithoutConstructor();
		$property = new \ReflectionProperty(\OCP\AppFramework\Controller::class, 'request');
		$property->setValue($controller, $request);

		return (new ReflectionMethod(ObjectsController::class, 'requestedMoveTarget'))->invoke($controller);
	}

	public function testMoveTargetIsTrimmed(): void {
		$this->assertSame(['archive', 'case'], $this->requestedMoveTarget(['targetRegister' => ' archive ', 'targetSchema' => 'case ']));
	}

	public function testMoveTargetWithABlankSchemaIsNull(): void {
		$this->assertNull($this->requestedMoveTarget(['targetRegister' => 'archive', 'targetSchema' => '  ']));
	}

	public function testMoveTargetWithoutARegisterIsNull(): void {
		$this->assertNull($this->requestedMoveTarget(['targetSchema' => 'case']));
	}
}
