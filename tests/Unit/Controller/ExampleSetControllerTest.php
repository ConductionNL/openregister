<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\ExampleSetController;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetAdminServiceInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
 */
class ExampleSetControllerTest extends TestCase {
	private IRequest&MockObject $request;
	private ExampleSetAdminServiceInterface&MockObject $sets;
	private ExampleSetController $controller;

	protected function setUp(): void {
		$this->request    = $this->createMock(IRequest::class);
		$this->sets       = $this->createMock(ExampleSetAdminServiceInterface::class);
		$this->controller = new ExampleSetController(request: $this->request, sets: $this->sets);
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function endpoints(): array {
		return ['index' => ['index'], 'run' => ['run'], 'check' => ['check'], 'install' => ['install'], 'remove' => ['remove']];
	}

	#[DataProvider('endpoints')]
	public function testEveryEndpointIsAdminOnly(string $method): void {
		$attributes = (new ReflectionMethod(ExampleSetController::class, $method))->getAttributes(AuthorizedAdminSetting::class);

		$this->assertCount(1, $attributes);
	}

	public function testIndexListsTheSets(): void {
		$this->sets->method('sets')->willReturn([['id' => 'conduction', 'apps' => ['openregister'], 'loaded' => false, 'run' => null]]);

		$response = $this->controller->index();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame('conduction', $response->getData()['sets'][0]['id']);
	}

	public function testRunIs404WhenTheSetNeverRan(): void {
		$this->sets->method('status')->willReturn(null);

		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller->run(set: 'conduction')->getStatus());
	}

	public function testRunReturnsTheRun(): void {
		$this->sets->method('status')->with('conduction')->willReturn(['state' => 'done', 'passwords' => ['anna' => 'x']]);

		$response = $this->controller->run(set: 'conduction');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['anna' => 'x'], $response->getData()['run']['passwords']);
	}

	public function testInstallPassesAdoptAndRefreshAndAnswers202(): void {
		$this->request->method('getParam')->willReturnMap([
			['refresh', false, 'true'],
			['adopt', [], ['admin', ['nested'], 7]],
		]);
		$this->sets->expects($this->never())->method('start');
		$this->sets->expects($this->once())->method('startRefreshingInstall')->with('zuiddrecht', ['admin', '7'])
			->willReturn(['outcome' => 'queued', 'message' => 'queued', 'run' => ['state' => 'queued']]);

		$this->assertSame(Http::STATUS_ACCEPTED, $this->controller->install(set: 'zuiddrecht')->getStatus());
	}

	public function testASecondRunIs409(): void {
		$this->request->method('getParam')->willReturnMap([['adopt', [], 'admin']]);
		$this->sets->expects($this->once())->method('start')->with('check', 'conduction', ['admin'])
			->willReturn(['outcome' => 'busy', 'message' => 'busy', 'run' => ['state' => 'running']]);

		$this->assertSame(Http::STATUS_CONFLICT, $this->controller->check(set: 'conduction')->getStatus());
	}

	public function testRemoveOfAnUnknownSetIs404(): void {
		$this->sets->expects($this->once())->method('start')->with('remove', 'nope')
			->willReturn(['outcome' => 'unknown-set', 'message' => 'no', 'run' => null]);

		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller->remove(set: 'nope')->getStatus());
	}

	/**
	 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-the-wizard-and-the-config-line-run-one-code-path
	 */
	public function testInstallPassesThePasswordAndDailyMarkAsRunOptions(): void {
		$this->request->method('getParam')->willReturnMap([
			['refresh', false, false],
			['adopt', [], []],
			['password', '', 'Demo-2026!'],
			['daily', false, '1'],
		]);
		$this->sets->expects($this->once())->method('start')
			->with('install', 'zuiddrecht', [], $this->callback(static fn (\OCA\OpenRegister\Service\ExampleSet\ExampleSetRunOptions $options): bool => $options->password === 'Demo-2026!' && $options->daily === true))
			->willReturn(['outcome' => 'queued', 'message' => 'queued', 'run' => ['state' => 'queued']]);

		$this->assertSame(Http::STATUS_ACCEPTED, $this->controller->install(set: 'zuiddrecht')->getStatus());
	}
}
