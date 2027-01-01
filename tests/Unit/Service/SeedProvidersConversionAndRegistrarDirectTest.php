<?php

/**
 * SeedProvidersConversionAndRegistrarDirectTest
 *
 * Small classes the tests only reached through their callers, called directly:
 * RegisterSeedActionProvidersEvent (a listener's provider lands in the
 * registry, collected once), ConversionJob::targetPath, McpListenerRegistrar,
 * ExampleSetPeopleRun and VtodoSelection::fromConfig.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/unit-test-coverage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Event\ToolRegistrationEvent;
use OCA\OpenRegister\Files\Service\File\Office\ConversionJob;
use OCA\OpenRegister\Mcp\Listener\Registrar\McpListenerRegistrar;
use OCA\OpenRegister\Mcp\Listener\ToolRegistrationListener;
use OCA\OpenRegister\Service\ConfigurationDeployment\RegisterSeedActionProvidersEvent;
use OCA\OpenRegister\Service\ConfigurationDeployment\SeedActionProviderInterface;
use OCA\OpenRegister\Service\ConfigurationDeployment\SeedActionProviderRegistry;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetAccountsInstall;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetAccountTerms;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetPeopleRun;
use OCA\OpenRegister\Service\ObjectSource\SourcedObjectBinding;
use OCA\OpenRegister\Service\ObjectSource\VtodoSelection;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Files\Folder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Direct calls on five small classes.
 */
#[CoversClass(\OCA\OpenRegister\Service\ConfigurationDeployment\RegisterSeedActionProvidersEvent::class)]
#[CoversClass(\OCA\OpenRegister\Files\Service\File\Office\ConversionJob::class)]
#[CoversClass(\OCA\OpenRegister\Mcp\Listener\Registrar\McpListenerRegistrar::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPeopleRun::class)]
#[CoversClass(\OCA\OpenRegister\Service\ObjectSource\VtodoSelection::class)]
#[UsesClass(\OCA\OpenRegister\Service\ConfigurationDeployment\SeedActionProviderRegistry::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAccountTerms::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAccountsInstall::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\SourcedObjectBinding::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\VtodoScope::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class SeedProvidersConversionAndRegistrarDirectTest extends TestCase {

	/**
	 * A seed provider with an id.
	 *
	 * @param string $id The id.
	 *
	 * @return SeedActionProviderInterface The provider.
	 */
	private function provider(string $id): SeedActionProviderInterface {
		$provider = $this->createMock(SeedActionProviderInterface::class);
		$provider->method('getId')->willReturn($id);

		return $provider;
	}//end provider()

	/**
	 * A provider a listener registers through the event is what the registry returns, and the event goes out once.
	 *
	 * @return void
	 */
	public function testAProviderRegisteredThroughTheEventLandsInTheRegistry(): void {
		$deck = $this->provider(id: 'deck');
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->expects($this->once())->method('dispatchTyped')->willReturnCallback(
			static function (object $event) use ($deck): void {
				self::assertInstanceOf(RegisterSeedActionProvidersEvent::class, $event);
				$event->registerProvider(provider: $deck);
			}
		);

		$registry = new SeedActionProviderRegistry(dispatcher: $dispatcher);

		$this->assertSame($deck, $registry->get(id: 'deck'));
		$this->assertSame(['deck' => $deck], $registry->all());
		$this->assertNull($registry->get(id: 'calendar'));
	}//end testAProviderRegisteredThroughTheEventLandsInTheRegistry()

	/**
	 * The event forwards to exactly the registry it was built with.
	 *
	 * @return void
	 */
	public function testTheEventRegistersIntoItsOwnRegistry(): void {
		$registry = new SeedActionProviderRegistry(dispatcher: $this->createMock(IEventDispatcher::class));
		$event = new RegisterSeedActionProvidersEvent(registry: $registry);
		$event->registerProvider(provider: $this->provider(id: 'talk'));
		$event->registerProvider(provider: $this->provider(id: 'mail'));

		$this->assertSame(['talk', 'mail'], array_keys($registry->all()));
	}//end testTheEventRegistersIntoItsOwnRegistry()

	/**
	 * The converted file sits next to the source folder, named with the target extension.
	 *
	 * @return void
	 */
	public function testTheConversionTargetPathIsFolderNameAndExtension(): void {
		$folder = $this->createMock(Folder::class);
		$folder->method('getPath')->willReturn('/anna/files/Besluiten');

		$job = new ConversionJob(folder: $folder, name: 'Collegeadvies', target: 'pdf');

		$this->assertSame('/anna/files/Besluiten/Collegeadvies.pdf', $job->targetPath());
		$this->assertSame('pdf', $job->target);
	}//end testTheConversionTargetPathIsFolderNameAndExtension()

	/**
	 * The MCP registrar wires the tool-registration listener and nothing else.
	 *
	 * @return void
	 */
	public function testTheMcpRegistrarWiresTheToolRegistrationListener(): void {
		$context = $this->createMock(IRegistrationContext::class);
		$context->expects($this->once())->method('registerEventListener')
			->with(ToolRegistrationEvent::class, ToolRegistrationListener::class);

		McpListenerRegistrar::register(context: $context);
	}//end testTheMcpRegistrarWiresTheToolRegistrationListener()

	/**
	 * A people run names its set and starts with an empty report of every section.
	 *
	 * @return void
	 */
	public function testAPeopleRunNamesItsSetAndStartsWithAnEmptyReport(): void {
		$install = new ExampleSetAccountsInstall(
			plan: [],
			terms: new ExampleSetAccountTerms(set: 'zuiddrecht', adopt: [], password: 'demo')
		);

		$run = new ExampleSetPeopleRun(install: $install, record: ['users' => []]);

		$this->assertSame('zuiddrecht', $run->set());
		$this->assertSame(
			['users' => [], 'groups' => [], 'memberships' => [], 'subAdmins' => [], 'passwords' => [], 'dropped' => []],
			$run->report
		);
	}//end testAPeopleRunNamesItsSetAndStartsWithAnEmptyReport()

	/**
	 * A selection keeps its binding and scopes tasks by the configured register and schemas.
	 *
	 * @return void
	 */
	public function testAVtodoSelectionKeepsItsBindingAndScopesByConfig(): void {
		$register = new Register();
		$register->setId(4);
		$schema = new Schema();
		$schema->setId(9);
		$binding = new SourcedObjectBinding(register: $register, schema: $schema);

		$selection = VtodoSelection::fromConfig(binding: $binding, config: ['register' => 7, 'schemas' => ['11', 12]]);

		$this->assertSame($binding, $selection->binding);
		$scoped = new \ReflectionObject($selection->scope);
		$registerId = $scoped->getProperty('registerId');
		$schemaIds = $scoped->getProperty('schemaIds');
		$this->assertSame(7, $registerId->getValue($selection->scope));
		$this->assertSame([11, 12], $schemaIds->getValue($selection->scope));
	}//end testAVtodoSelectionKeepsItsBindingAndScopesByConfig()
}//end class
