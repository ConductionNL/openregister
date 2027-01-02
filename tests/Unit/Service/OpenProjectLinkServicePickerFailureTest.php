<?php

/**
 * OpenProjectLinkService: a picker call that fails for any other reason is a logged 503.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use Exception;
use OCA\OpenRegister\Db\OpenProjectLinkMapperInterface;
use OCA\OpenRegister\Service\Integration\ExternalIntegrationRouterInterface;
use OCA\OpenRegister\Service\Integration\Providers\OpenProjectProvider;
use OCA\OpenRegister\Service\Integration\UpstreamRequest;
use OCA\OpenRegister\Service\LinkServiceRuntime;
use OCA\OpenRegister\Service\OpenProjectLinkService;
use OCP\App\IAppManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\OpenProjectLinkService::class)]
#[UsesClass(\OCA\OpenRegister\Service\LinkServiceRuntime::class)]
#[UsesClass(\OCA\OpenRegister\Service\Integration\UpstreamRequest::class)]
final class OpenProjectLinkServicePickerFailureTest extends TestCase {

	/**
	 * An unexpected router failure becomes "currently unavailable" (503), with the cause logged.
	 *
	 * @return void
	 */
	public function testAnUnexpectedFailureIsALogged503(): void {
		$provider = $this->createMock(OpenProjectProvider::class);
		$router   = $this->createMock(ExternalIntegrationRouterInterface::class);
		$router->expects($this->once())->method('call')
			->with(
				$this->identicalTo($provider),
				$this->callback(static fn (UpstreamRequest $r): bool => $r->method === 'GET' && $r->options === ['headers' => ['Accept' => 'application/json']])
			)
			->willThrowException(new RuntimeException('socket closed'));

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with('OpenProjectLinkService::getAvailableWorkPackages failed: socket closed');

		$service = new OpenProjectLinkService(
			$this->createMock(OpenProjectLinkMapperInterface::class),
			$provider,
			$router,
			new LinkServiceRuntime($this->createMock(IAppManager::class), $this->createMock(IUserSession::class), $logger)
		);

		try {
			(new \ReflectionMethod(OpenProjectLinkService::class, 'callPicker'))
				->invoke($service, ['headers' => ['Accept' => 'application/json']]);
			$this->fail('The failure was swallowed.');
		} catch (Exception $e) {
			$this->assertSame('OpenProject is currently unavailable', $e->getMessage());
			$this->assertSame(503, $e->getCode());
		}
	}//end testAnUnexpectedFailureIsALogged503()
}//end class
