<?php

/**
 * ConfigurationSettingsControllerUpdatesTest
 *
 * Direct tests of the four section updates no test called:
 * updateRbacSettings, updateOrganisationSettings, updateMultitenancySettings
 * and updateRetentionSettings. Each hands the request's parameters to its
 * own settings method and answers the result; a failure answers 500 with
 * the message and logs which action failed.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 * @spec openspec/specs/tenant-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Settings;

use Exception;
use OCA\OpenRegister\Controller\Settings\ConfigurationSettingsController;
use OCA\OpenRegister\Controller\Support\ConfigurationSettingsControllerServices;
use OCA\OpenRegister\Kernel\Contracts\AppSettingsInterface;
use OCA\OpenRegister\Service\Settings\RetentionBelowGovernmentFloorException;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Section updates of {@see ConfigurationSettingsController}.
 */
class ConfigurationSettingsControllerUpdatesTest extends TestCase {

	/**
	 * Each controller action and the one settings method it must call.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function sections(): array {
		return [
			'rbac' => ['updateRbacSettings', 'updateRbacSettingsOnly'],
			'organisation' => ['updateOrganisationSettings', 'updateOrganisationSettingsOnly'],
			'multitenancy' => ['updateMultitenancySettings', 'updateMultitenancySettingsOnly'],
			'retention' => ['updateRetentionSettings', 'updateRetentionSettingsOnly'],
		];
	}//end sections()

	/**
	 * A controller over a request carrying the given parameters.
	 *
	 * @param AppSettingsInterface $settings The settings service.
	 * @param LoggerInterface $logger The logger.
	 * @param array<string, mixed> $params The request's parameters.
	 *
	 * @return ConfigurationSettingsController
	 */
	private function controller(AppSettingsInterface $settings, LoggerInterface $logger, array $params): ConfigurationSettingsController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn($params);

		return new ConfigurationSettingsController(
			$request,
			new ConfigurationSettingsControllerServices(settingsService: $settings, logger: $logger)
		);
	}//end controller()

	/**
	 * The request's parameters reach the section's own settings method, and its result is answered with 200.
	 *
	 * @param string $action The controller action.
	 * @param string $method The settings method it calls.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#scenario-update-rbac-settings
	 */
	#[DataProvider('sections')]
	public function testParamsReachTheSectionsOwnMethod(string $action, string $method): void {
		$params = ['enabled' => true, 'defaultOrganisation' => 'org-1'];
		$settings = $this->createMock(AppSettingsInterface::class);
		$settings->expects($this->once())->method($method)->with($params)->willReturn(['saved' => $method]);
		foreach (self::sections() as [, $other]) {
			if ($other !== $method) {
				$settings->expects($this->never())->method($other);
			}
		}

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('error');

		$response = $this->controller($settings, $logger, $params)->$action();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['saved' => $method], $response->getData());
	}//end testParamsReachTheSectionsOwnMethod()

	/**
	 * A failing save answers 500 with the message and logs the action that failed.
	 *
	 * @param string $action The controller action.
	 * @param string $method The settings method it calls.
	 *
	 * @return void
	 */
	#[DataProvider('sections')]
	public function testAFailureAnswers500AndLogsTheAction(string $action, string $method): void {
		$error = new Exception('Opslaan mislukt');
		$settings = $this->createMock(AppSettingsInterface::class);
		$settings->method($method)->willThrowException($error);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'[ConfigurationSettingsController] {action} failed',
			['action' => $action, 'exception' => $error]
		);

		$response = $this->controller($settings, $logger, [])->$action();

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => 'Opslaan mislukt'], $response->getData());
	}//end testAFailureAnswers500AndLogsTheAction()

	/**
	 * A retention under the government-record floor answers 400 with the reason, and is not logged as a failure.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-government-records-enforce-minimum-retention
	 */
	public function testARetentionUnderTheGovernmentFloorAnswers400(): void {
		$refusal = new RetentionBelowGovernmentFloorException('objectDeleteRetention must be at least ten years');
		$settings = $this->createMock(AppSettingsInterface::class);
		$settings->method('updateRetentionSettingsOnly')->willThrowException($refusal);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('error');

		$response = $this->controller($settings, $logger, ['objectDeleteRetention' => 283824000000])->updateRetentionSettings();

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['error' => 'objectDeleteRetention must be at least ten years'], $response->getData());
	}//end testARetentionUnderTheGovernmentFloorAnswers400()
}//end class
