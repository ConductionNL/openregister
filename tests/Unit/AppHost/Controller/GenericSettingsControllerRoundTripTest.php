<?php

/**
 * AppHost GenericSettingsControllerBase: settings written by `update` are what `index` reads back.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\AppHost\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/apphost-settings-plane/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost\Controller;

use OCA\OpenRegister\AppHost\Controller\GenericSettingsControllerBase;
use OCA\OpenRegister\AppHost\Service\GenericSettingsService;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Scenario: Canonical settings round-trip.
 */
class GenericSettingsControllerRoundTripTest extends TestCase {

	/**
	 * A controller over a settings service that keeps what it is given.
	 *
	 * @param array<string,mixed> $stored  The persisted settings, changed by the service.
	 * @param array<string,mixed> $params  The parameters of the update request.
	 *
	 * @return GenericSettingsControllerBase
	 */
	private function controller(array &$stored, array $params=[]): GenericSettingsControllerBase {
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn($params);

		$service = $this->createMock(GenericSettingsService::class);
		$service->method('getSettings')->willReturnCallback(static function () use (&$stored): array {
			return $stored;
		});
		$service->method('updateSettings')->willReturnCallback(static function (array $data) use (&$stored): array {
			$stored = array_merge($stored, $data);
			return $stored;
		});
		$service->method('featureSettings')->willReturn([]);

		return new class('leafapp', $request, $service, $this->createMock(LoggerInterface::class)) extends GenericSettingsControllerBase {
		};
	}//end controller()

	/**
	 * Settings read, modified through `update` and read again come back as written.
	 *
	 * @return void
	 */
	public function testSettingsReadModifiedAndReReadReflectThePersistedValues(): void {
		$stored = ['isAdmin' => true, 'register' => 'reg-1', 'mode' => 'standard'];

		$before = $this->controller(stored: $stored)->index();
		$this->assertSame(Http::STATUS_OK, $before->getStatus());
		$this->assertSame('standard', $before->getData()['mode']);

		$updated = $this->controller(stored: $stored, params: ['mode' => 'strict'])->update();
		$this->assertSame(Http::STATUS_OK, $updated->getStatus());
		$this->assertSame('strict', $updated->getData()['mode']);

		$after = $this->controller(stored: $stored)->index();
		$this->assertSame('strict', $after->getData()['mode']);
		$this->assertSame('reg-1', $after->getData()['register']);
	}//end testSettingsReadModifiedAndReReadReflectThePersistedValues()
}//end class
