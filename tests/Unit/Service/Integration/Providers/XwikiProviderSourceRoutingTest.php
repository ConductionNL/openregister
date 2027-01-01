<?php

/**
 * An XWiki list call goes through the OpenConnector source `xwiki` and hands the
 * connector the source with its configured authentication.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Integration\Providers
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
 * @spec openspec/specs/integration-xwiki/spec.md#requirement-external-routing-via-openconnector
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration\Providers;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable Squiz.Classes.ClassFileName.NoMatch -- small stand-ins live beside the test.
// phpcs:disable PSR1.Classes.ClassDeclaration.MultipleClasses -- small stand-ins live beside the test.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\Integration\ExternalIntegrationRouter;
use OCA\OpenRegister\Service\Integration\Providers\ConnectorRouting;
use OCA\OpenRegister\Service\Integration\Providers\XwikiProvider;
use OCA\OpenRegister\Service\ObjectService;
use OCP\App\IAppManager;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * A connector CallService that records the call it is handed.
 */
class XwikiRoutingRecordingCallService {
	/**
	 * The arguments of the last call.
	 *
	 * @var array<int, mixed>
	 */
	public array $seen = [];

	public function call($source, string $path, string $method, array $options) {
		$this->seen = [$source, $path, $method, $options];

		return ['results' => [['id' => 'Dept.Policy', 'title' => 'Policy', 'space' => 'Dept']]];
	}//end call()
}//end class

/**
 * The XWiki provider through the real router.
 */
class XwikiProviderSourceRoutingTest extends TestCase {

	public function testAListCallIsDispatchedThroughTheXwikiSourceWithItsBasicAuth(): void {
		$source = new ObjectEntity();
		$source->setObject(
			[
				'slug'          => 'xwiki',
				'location'      => 'https://wiki.example.gov/xwiki/rest/',
				'authorization' => 'basic',
				'configuration' => ['authentication' => ['username' => 'svc', 'password' => 'secret']],
			]
		);

		$requestedIds = [];
		$objects      = $this->getMockBuilder(ObjectService::class)
			->disableOriginalConstructor()
			->onlyMethods(['find'])
			->getMock();
		$objects->method('find')->willReturnCallback(
			function (...$args) use ($source, &$requestedIds) {
				$requestedIds[] = $args['sourceId'] ?? ($args[0] ?? null);

				return $source;
			}
		);

		$callService = new XwikiRoutingRecordingCallService();
		$container   = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($objects, $callService) {
				if ($id === ObjectOperationsInterface::class) {
					return $objects;
				}

				return $callService;
			}
		);

		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isInstalled')->willReturn(true);
		$appManager->method('isEnabledForUser')->willReturn(true);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		$router   = new ExternalIntegrationRouter($appManager, $container, new NullLogger());
		$provider = new XwikiProvider(routing: new ConnectorRouting($router, $appManager, $l10n));

		$rows = $provider->list(new ObjectRef(register: 'r1', schema: 's1', id: ''), []);

		$this->assertSame(['xwiki'], $requestedIds);
		$this->assertSame($source, $callService->seen[0]);
		$this->assertSame('basic', $callService->seen[0]->getObject()['authorization']);
		$this->assertSame('svc', $callService->seen[0]->getObject()['configuration']['authentication']['username']);
		$this->assertSame('GET', $callService->seen[2]);
		$this->assertSame('Dept.Policy', $rows[0]['id']);
	}//end testAListCallIsDispatchedThroughTheXwikiSourceWithItsBasicAuth()
}//end class
