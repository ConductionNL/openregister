<?php

/**
 * AppHost GenericSettingsController — auth-posture parity tests.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\AppHost\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost\Controller;

use OCA\OpenRegister\AppHost\Controller\GenericSettingsController;
use OCA\OpenRegister\AppHost\Service\AppHostSettingsService;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The register binding MUST be stripped for non-admins (IDOR-safe / ADR-005).
 */
class GenericSettingsControllerTest extends TestCase {
	private function controller(AppHostSettingsService $svc): GenericSettingsController {
		return new GenericSettingsController('myapp', $this->createMock(IRequest::class), $svc);
	}//end controller()

	public function testIndexStripsRegisterForNonAdmin(): void {
		$svc = $this->createMock(AppHostSettingsService::class);
		$svc->method('getSettings')->willReturn(['register' => 'secret-uuid', 'isAdmin' => false, 'openregisters' => true]);

		$data = $this->controller($svc)->index()->getData();
		$this->assertArrayNotHasKey('register', $data, 'register UUID must not leak to non-admins');
	}//end testIndexStripsRegisterForNonAdmin()

	public function testIndexKeepsRegisterForAdmin(): void {
		$svc = $this->createMock(AppHostSettingsService::class);
		$svc->method('getSettings')->willReturn(['register' => 'secret-uuid', 'isAdmin' => true, 'openregisters' => true]);

		$data = $this->controller($svc)->index()->getData();
		$this->assertSame('secret-uuid', $data['register']);
	}//end testIndexKeepsRegisterForAdmin()

	public function testIndexCarriesNoAdminRequiredAttribute(): void {
		// index() is reachable by any authenticated user (it self-gates by stripping).
		$rm = new ReflectionMethod(GenericSettingsController::class, 'index');
		$attrs = array_map(static fn ($a) => $a->getName(), $rm->getAttributes());
		$this->assertContains('OCP\\AppFramework\\Http\\Attribute\\NoAdminRequired', $attrs);
	}//end testIndexCarriesNoAdminRequiredAttribute()

	public function testCreateAndLoadAreFullAdminOnly(): void {
		// create()/update()/load() carry NO NoAdminRequired attribute → NC default full-admin gate.
		foreach (['create', 'update', 'load'] as $method) {
			$rm = new ReflectionMethod(GenericSettingsController::class, $method);
			$attrs = array_map(static fn ($a) => $a->getName(), $rm->getAttributes());
			$this->assertNotContains(
				'OCP\\AppFramework\\Http\\Attribute\\NoAdminRequired',
				$attrs,
				"$method() must remain full-admin-only (no NoAdminRequired)"
			);
		}
	}//end testCreateAndLoadAreFullAdminOnly()

	public function testIndexCarriesTheTogglesAndTheirDeclarations(): void {
		$svc = $this->createMock(AppHostSettingsService::class);
		$svc->method('getSettings')->willReturn(['isAdmin' => true]);
		$svc->method('featureSettings')->willReturn(['features' => ['ai-summary' => false], 'featureDeclarations' => [['key' => 'ai-summary', 'label' => 'AI summary', 'default' => true]]]);

		$data = $this->controller($svc)->index()->getData();

		$this->assertSame(['ai-summary' => false], $data['features']);
		$this->assertSame('AI summary', $data['featureDeclarations'][0]['label']);
	}//end testIndexCarriesTheTogglesAndTheirDeclarations()

	public function testUpdateWritesTheToggles(): void {
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn(['features' => ['ai-summary' => false]]);
		$svc = $this->createMock(AppHostSettingsService::class);
		$svc->expects($this->once())->method('updateFeatures')->with(['ai-summary' => false])->willReturn(['ai-summary' => false]);
		$svc->method('updateSettings')->willReturn(['isAdmin' => true]);
		$svc->method('featureSettings')->willReturn(['features' => ['ai-summary' => false], 'featureDeclarations' => []]);

		$response = (new GenericSettingsController('myapp', $request, $svc))->update();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['ai-summary' => false], $response->getData()['config']['features']);
	}//end testUpdateWritesTheToggles()

	public function testAnUndeclaredToggleRefusesTheWholeRequest(): void {
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn(['features' => ['unknown' => true], 'register' => 'r-1']);
		$svc = $this->createMock(AppHostSettingsService::class);
		$svc->method('updateFeatures')->willThrowException(new \OCA\OpenRegister\AppHost\Exception\FeatureToggleRefusedException(appId: 'myapp', key: 'unknown'));
		$svc->expects($this->never())->method('updateSettings');

		$response = (new GenericSettingsController('myapp', $request, $svc))->update();

		$this->assertSame(422, $response->getStatus());
		$this->assertStringContainsString('unknown', $response->getData()['message']);
	}//end testAnUndeclaredToggleRefusesTheWholeRequest()
}//end class
