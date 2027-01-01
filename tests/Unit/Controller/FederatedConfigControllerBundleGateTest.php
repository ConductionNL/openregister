<?php

/**
 * Packaging configuration for sharing is gated exactly like publishing it.
 *
 * `POST /api/federated-config/bundle` is `#[NoAdminRequired]` and produces the
 * byte-for-byte payload `publish()` pushes to GitHub — the same
 * `IShareableConfigType::serialise()` call, minus the round-trip. `publish()`
 * checked `FederatedConfigAccess::canPublish()`; `bundle()` checked nothing, so
 * anyone the publish gate refused could ask for the export directly and do what
 * they liked with it. A gate one endpoint enforces and its twin does not is not
 * a gate.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\FederatedConfigController;
use OCA\OpenRegister\Service\Config\FederatedConfigAccess;
use OCA\OpenRegister\Service\Config\FederatedConfigService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\FederatedConfigControllerFactory;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The publish gate on the bundle endpoint.
 */
#[CoversClass(\OCA\OpenRegister\Controller\FederatedConfigController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ControllerSession::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FederatedConfigControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Exception\NotAuthorizedException::class)]
class FederatedConfigControllerBundleGateTest extends TestCase {

	/**
	 * The federation engine, mocked.
	 *
	 * @var FederatedConfigService&MockObject
	 */
	private FederatedConfigService&MockObject $service;

	/**
	 * The publish/install gate, mocked.
	 *
	 * @var FederatedConfigAccess&MockObject
	 */
	private FederatedConfigAccess&MockObject $access;

	/**
	 * The request, mocked.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest&MockObject $request;

	/**
	 * The controller under test.
	 *
	 * @var FederatedConfigController
	 */
	private FederatedConfigController $controller;

	/**
	 * Build the controller over mocked collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->service = $this->createMock(FederatedConfigService::class);
		$this->access = $this->createMock(FederatedConfigAccess::class);
		$this->request = $this->createMock(IRequest::class);

		$this->controller = FederatedConfigControllerFactory::create(
			'openregister',
			$this->request,
			$this->service,
			$this->access,
			new \OCA\OpenRegister\Controller\Support\ControllerSession($this->createMock(IUserSession::class), $this->createMock(IGroupManager::class), $this->createMock(\Psr\Log\LoggerInterface::class)),
			$this->createMock(IConfig::class));

	}//end setUp()

	/**
	 * THE SECURITY PROPERTY. A caller the publish gate refuses gets a 403 and
	 * NO export — the serialiser is never reached, so nothing is packaged and
	 * then discarded.
	 *
	 * @return void
	 */
	public function testACallerWhoMayNotPublishCannotBundle(): void {
		$this->access->method('canPublish')->willReturn(false);
		$this->service->expects($this->never())->method('bundle');
		$this->request->method('getParam')->willReturn('openregister.flows');

		$response = $this->controller->bundle();

		$this->assertSame(403, $response->getStatus());

	}//end testACallerWhoMayNotPublishCannotBundle()

	/**
	 * The positive control: a caller the gate allows still gets the bundle.
	 * Without this, the refusal above is satisfied by an endpoint that refuses
	 * everyone.
	 *
	 * @return void
	 */
	public function testACallerWhoMayPublishStillGetsTheBundle(): void {
		$this->access->method('canPublish')->willReturn(true);
		$this->service->expects($this->once())
			->method('bundle')
			->willReturn(['type' => 'openregister.flows', 'flows' => []]);
		$this->request->method('getParam')->willReturn('openregister.flows');

		$response = $this->controller->bundle();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame('openregister.flows', $response->getData()['type']);

	}//end testACallerWhoMayPublishStillGetsTheBundle()

	/**
	 * A bundle refused for its crossing rule answers 403, not 500.
	 *
	 * @return void
	 */
	public function testAnInstallRefusedForACrossingRuleIsAForbidden(): void {
		$this->access->method('canInstall')->willReturn(true);
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => (['type' => 'demo.type', 'repo' => 'o/r', 'path' => 'b.json'][$key] ?? $default)
		);
		$this->service->method('fetchBundle')->willReturn(['type' => 'demo.type']);
		$this->service->method('install')->willThrowException(new \RuntimeException('Only an administrator may ... (crossOrganisation: true)'));

		$this->assertSame(403, $this->controller->install()->getStatus());

	}//end testAnInstallRefusedForACrossingRuleIsAForbidden()

	/**
	 * A bundle refused because it would change a register or schema the caller
	 * may not manage, or because it seeds objects, answers 403, not 500.
	 *
	 * @return void
	 */
	public function testAnInstallRefusedByTheManageGuardIsAForbidden(): void {
		$this->access->method('canInstall')->willReturn(true);
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => (['type' => 'demo.type', 'repo' => 'o/r', 'path' => 'b.json'][$key] ?? $default)
		);
		$this->service->method('fetchBundle')->willReturn(['type' => 'demo.type']);
		$this->service->method('install')->willThrowException(
			new \OCA\OpenRegister\Exception\NotAuthorizedException('Only an administrator may install a bundle that seeds objects')
		);

		$response = $this->controller->install();

		$this->assertSame(403, $response->getStatus());
		$this->assertSame(['error' => 'Only an administrator may install a bundle that seeds objects'], $response->getData());

	}//end testAnInstallRefusedByTheManageGuardIsAForbidden()

	/**
	 * A blank type is a 400 and nothing is packaged.
	 *
	 * @return void
	 */
	public function testABundleWithoutATypeIsABadRequest(): void {
		$this->access->method('canPublish')->willReturn(true);
		$this->service->expects($this->never())->method('bundle');
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => (['type' => '   '][$key] ?? $default)
		);

		$response = $this->controller->bundle();

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['error' => 'A bundle needs a type.'], $response->getData());

	}//end testABundleWithoutATypeIsABadRequest()

	/**
	 * An unknown type is a 404; any other failure while packaging is a 500.
	 *
	 * @return void
	 */
	public function testAnUnknownTypeIsNotFoundAndAnyOtherFailureIsAServerError(): void {
		$this->access->method('canPublish')->willReturn(true);
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => (['type' => ' demo.type ', 'selection' => ['a']][$key] ?? $default)
		);
		$calls = 0;
		$this->service->method('bundle')->willReturnCallback(
			function (string $typeId, array $selection) use (&$calls): array {
				$this->assertSame('demo.type', $typeId);
				$this->assertSame(['a'], $selection);
				$calls++;
				if ($calls === 1) {
					throw new \UnexpectedValueException('No configuration type demo.type');
				}

				throw new \RuntimeException('disk full');
			}
		);

		$unknown = $this->controller->bundle();
		$failed  = $this->controller->bundle();

		$this->assertSame(404, $unknown->getStatus());
		$this->assertSame(['error' => 'No configuration type demo.type'], $unknown->getData());
		$this->assertSame(500, $failed->getStatus());

	}//end testAnUnknownTypeIsNotFoundAndAnyOtherFailureIsAServerError()
}//end class
