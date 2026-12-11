<?php

/**
 * Unit tests for the argument guard of MessageDispatchProvider::dispatch().
 *
 * Covers:
 *  - dispatch() without an OutboundMessage needs both a path and a body; a
 *    missing body is refused before the router is touched
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Integration\Providers
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-10-05-messaging-dispatch-leaf/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration\Providers;

use InvalidArgumentException;
use OCA\OpenRegister\Service\Integration\ExternalIntegrationRouter;
use OCA\OpenRegister\Service\Integration\Providers\ConnectorRouting;
use OCA\OpenRegister\Service\Integration\Providers\MessageDispatchProvider;
use OCP\App\IAppManager;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The path-and-body guard of MessageDispatchProvider::dispatch().
 */
#[CoversClass(MessageDispatchProvider::class)]
#[UsesClass(ConnectorRouting::class)]
class MessageDispatchProviderTailTest extends TestCase {

	/**
	 * A path without a body is refused and nothing is sent.
	 *
	 * @return void
	 */
	public function testAPathWithoutABodyIsRefused(): void {
		$router = $this->createMock(ExternalIntegrationRouter::class);
		$router->expects($this->never())->method($this->anything());

		$provider = new MessageDispatchProvider(
			routing: new ConnectorRouting($router, $this->createMock(IAppManager::class), $this->createMock(IL10N::class)),
			logger: $this->createMock(LoggerInterface::class)
		);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('dispatch() needs a path and a body, or an OutboundMessage.');
		$provider->dispatch(source: 'cmcom-sms', path: '/messages');
	}//end testAPathWithoutABodyIsRefused()
}//end class
