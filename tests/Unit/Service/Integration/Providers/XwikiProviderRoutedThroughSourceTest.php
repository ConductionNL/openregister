<?php

/**
 * Scenario test for the XWiki provider's external routing.
 *
 * The provider lists pages through the real ExternalIntegrationRouter, which has
 * to read the OpenConnector source named `xwiki` and send a GET call to it.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Integration\Providers
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/integration-xwiki/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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
use Psr\Log\LoggerInterface;

/**
 * A connector call service that records the call it was asked to make.
 */
class XwikiRoutedCallRecorder {

	/**
	 * The method, path and options of the last call.
	 *
	 * @var array<int, mixed>
	 */
	public array $seen = [];

	public function request($source, string $method, string $path, array $options) {
		$this->seen = [$source, $method, $path, $options];

		return ['statusCode' => 200, 'response' => ['body' => '{"results":[]}']];
	}//end request()
}//end class

/**
 * Proves the XWiki provider reaches XWiki through the OpenConnector source it declares.
 */
final class XwikiProviderRoutedThroughSourceTest extends TestCase {

	/**
	 * Scenario: CRUD calls reach XWiki via OpenConnector source.
	 *
	 * @spec openspec/specs/integration-xwiki/spec.md#scenario-crud-calls-reach-xwiki-via-openconnector-source
	 *
	 * @return void
	 */
	public function testAListCallIsDispatchedAsAGetThroughTheXwikiSource(): void {
		$asked  = [];
		$source = new ObjectEntity();
		$source->setObject(['slug' => 'xwiki', 'location' => 'https://wiki.example']);

		$objects = $this->getMockBuilder(ObjectService::class)->disableOriginalConstructor()->onlyMethods(['find'])->getMock();
		$objects->method('find')->willReturnCallback(
			static function (string $id) use (&$asked, $source) {
				$asked[] = $id;
				return $source;
			}
		);

		$recorder  = new XwikiRoutedCallRecorder();
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($objects, $recorder) {
				if ($id === ObjectOperationsInterface::class) {
					return $objects;
				}

				return $recorder;
			}
		);

		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isInstalled')->willReturn(true);
		$appManager->method('isEnabledForUser')->willReturn(true);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		$router   = new ExternalIntegrationRouter($appManager, $container, $this->createMock(LoggerInterface::class));
		$provider = new XwikiProvider(routing: new ConnectorRouting($router, $appManager, $l10n));

		$provider->list(new ObjectRef(register: 'r1', schema: 's1', id: ''));

		$this->assertSame(['xwiki'], array_unique($asked), 'the router reads exactly the source the provider declares');
		$this->assertSame('GET', $recorder->seen[1], 'a list is a GET call');
		$this->assertSame($source, $recorder->seen[0], 'the call goes to the xwiki source object');
	}//end testAListCallIsDispatchedAsAGetThroughTheXwikiSource()
}//end class
