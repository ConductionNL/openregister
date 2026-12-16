<?php

/**
 * Unit tests for IntegrationRegistryController.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/admin-settings/spec.md#requirement-the-integration-registry-is-a-tab-of-the-page-not-a-second-admin-form
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\IntegrationRegistryController;
use OCA\OpenRegister\Settings\IntegrationRegistryRows;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * The admin page's integration registry endpoint.
 */
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(IntegrationRegistryController::class)]
class IntegrationRegistryControllerTest extends TestCase {
	/**
	 * Build the controller over a rows service stand-in.
	 *
	 * @param IntegrationRegistryRows $rows   The rows service.
	 * @param LoggerInterface|null    $logger The logger.
	 *
	 * @return IntegrationRegistryController
	 */
	private function controller(IntegrationRegistryRows $rows, ?LoggerInterface $logger = null): IntegrationRegistryController {
		return new IntegrationRegistryController(
			appName: 'openregister',
			request: $this->createMock(IRequest::class),
			rows: $rows,
			logger: $logger ?? $this->createMock(LoggerInterface::class),
		);
	}//end controller()

	public function testIndexAnswersTheRowsWith200(): void {
		$row = ['id' => 'xwiki', 'label' => 'XWiki', 'status' => 'ok', 'configureUrl' => 'http://nc/x'];
		$rows = $this->createMock(IntegrationRegistryRows::class);
		$rows->expects($this->once())->method('rows')->willReturn([$row]);

		$response = $this->controller($rows)->index();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['rows' => [$row]], $response->getData());
	}//end testIndexAnswersTheRowsWith200()

	public function testAFailingRegistryAnswers500AndIsLogged(): void {
		$rows = $this->createMock(IntegrationRegistryRows::class);
		$rows->method('rows')->willThrowException(new \RuntimeException('probe exploded'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')
			->with('[IntegrationRegistryController] index failed', $this->arrayHasKey('exception'));

		$response = $this->controller($rows, $logger)->index();

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['message' => 'Failed to list integrations'], $response->getData());
	}//end testAFailingRegistryAnswers500AndIsLogged()

	public function testTheEndpointIsForAdministratorsOnly(): void {
		$method = new ReflectionMethod(IntegrationRegistryController::class, 'index');
		$this->assertSame([], $method->getAttributes(NoAdminRequired::class));
		$this->assertSame([], $method->getAttributes(PublicPage::class));
	}//end testTheEndpointIsForAdministratorsOnly()
}//end class
