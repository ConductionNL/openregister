<?php

/**
 * Unit tests for SearchRegistrar.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search;

use OCA\OpenRegister\Kernel\Contracts\Core\ViewFinderInterface;
use OCA\OpenRegister\Search\Db\ViewMapper;
use OCA\OpenRegister\Kernel\Contracts\ViewNamingDocumentsInterface;
use OCA\OpenRegister\Search\Service\ViewNamingDocuments;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaDeclarationChecksInterface;
use OCA\OpenRegister\Listener\UniqueHintDeclarationCheckListener;
use OCA\OpenRegister\Search\Listener\AggregationDeclarationCheckListener;
use OCA\OpenRegister\Kernel\Contracts\Core\FilterPlaceholdersInterface;
use OCA\OpenRegister\Search\SearchRegistrar;
use OCA\OpenRegister\Kernel\Contracts\PropertySearchProfileInterface;
use OCA\OpenRegister\Search\Service\Search\PlaceholderResolverInterface;
use OCA\OpenRegister\Search\Service\Vectorization\VectorEmbeddingsInterface;
use OCA\OpenRegister\Search\Service\VectorizationService;
use OCA\OpenRegister\Service\Vectorization\Strategies\FileVectorizationStrategy;
use OCA\OpenRegister\Service\Vectorization\Strategies\FileVectorizationStrategyInterface;
use OCA\OpenRegister\Service\Vectorization\Strategies\ObjectVectorizationStrategy;
use OCA\OpenRegister\Service\Vectorization\Strategies\ObjectVectorizationStrategyInterface;
use OCA\OpenRegister\Tests\Unit\AppHost\RecordingRegistrationContext;
use OCP\AppFramework\IAppContainer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Search\SearchRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\VectorizationService::class)]
#[UsesClass(\OCA\OpenRegister\Search\SearchWiring::class)]
#[UsesClass(\OCA\OpenRegister\Search\SearchProviderRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Compat\DirectServiceAliases::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class SearchRegistrarTest extends TestCase {

	/**
	 * The vectorization service is built with both strategies registered.
	 *
	 * @return void
	 */
	public function testTheVectorizationServiceGetsTheFileAndObjectStrategies(): void {
		$context = new RecordingRegistrationContext();
		SearchRegistrar::register(context: $context);

		$this->assertSame([VectorizationService::class], $context->services);

		$file   = $this->createMock(FileVectorizationStrategy::class);
		$object = $this->createMock(ObjectVectorizationStrategy::class);
		$doubles = [
			VectorEmbeddingsInterface::class => $this->createMock(VectorEmbeddingsInterface::class),
			LoggerInterface::class => $this->createMock(LoggerInterface::class),
			FileVectorizationStrategyInterface::class => $file,
			ObjectVectorizationStrategyInterface::class => $object,
		];
		$container = $this->createMock(IAppContainer::class);
		$container->method('get')->willReturnCallback(static fn (string $id) => $doubles[$id]);

		$service = $context->factories[VectorizationService::class]($container);

		$this->assertInstanceOf(VectorizationService::class, $service);
		$strategies = (new \ReflectionProperty($service, 'strategies'))->getValue($service);
		$this->assertSame(['file' => $file, 'object' => $object], $strategies);
	}//end testTheVectorizationServiceGetsTheFileAndObjectStrategies()

	/**
	 * Every interface is bound to a class that implements it.
	 *
	 * @return void
	 */
	public function testEveryInterfaceIsBoundToItsImplementation(): void {
		$context = new RecordingRegistrationContext();
		SearchRegistrar::register(context: $context);

		$expected = [];
		foreach (SearchRegistrar::bindings() as $contract => $service) {
			$this->assertTrue(is_subclass_of($service, $contract), $service . ' implements ' . $contract);
			$expected[] = ['alias' => $contract, 'target' => $service];
		}

		$this->assertCount(35, $expected);
		$this->assertSame(\OCA\OpenRegister\Service\Quality\TextSignatureStore::class, SearchRegistrar::bindings()[\OCA\OpenRegister\Kernel\Contracts\Core\TextSignatureStoreInterface::class]);
		$this->assertSame(\OCA\OpenRegister\Search\Service\PersonalViews::class, SearchRegistrar::bindings()[\OCA\OpenRegister\Kernel\Contracts\Search\PersonalViewsInterface::class]);
		$this->assertSame(\OCA\OpenRegister\Search\Service\ViewSeeding::class, SearchRegistrar::bindings()[\OCA\OpenRegister\Kernel\Contracts\Search\ViewSeedInterface::class]);
		$this->assertSame(\OCA\OpenRegister\Search\Service\PrivateViewCreator::class, SearchRegistrar::bindings()[\OCA\OpenRegister\Kernel\Contracts\PrivateViewCreatorInterface::class]);
		$this->assertSame(\OCA\OpenRegister\Search\Service\Reporting\ScheduledTemplateReport::class, SearchRegistrar::bindings()[\OCA\OpenRegister\Kernel\Contracts\ScheduledTemplateReportInterface::class]);
		$this->assertSame(\OCA\OpenRegister\Service\GraphQL\AdminQueryRunner::class, SearchRegistrar::bindings()[\OCA\OpenRegister\Kernel\Contracts\AdminQueryRunnerInterface::class]);
		$this->assertSame(ViewMapper::class, SearchRegistrar::bindings()[ViewFinderInterface::class]);
		$this->assertSame(\OCA\OpenRegister\Search\Service\ObjectVectorizer::class, SearchRegistrar::bindings()[\OCA\OpenRegister\Kernel\Contracts\ObjectVectorizerInterface::class]);
		$this->assertSame(ViewNamingDocuments::class, SearchRegistrar::bindings()[ViewNamingDocumentsInterface::class]);
		$this->assertSame(\OCA\OpenRegister\Search\Service\ViewPersonalState::class, SearchRegistrar::bindings()[\OCA\OpenRegister\Kernel\Contracts\Search\PersonalStateSectionInterface::class]);
		$this->assertSame($expected, $context->aliases);
	}//end testEveryInterfaceIsBoundToItsImplementation()

	/**
	 * Search registers its own schema-save listeners, the aggregations and unique-hint checks, for the declaration checks event only.
	 *
	 * @return void
	 */
	public function testTheDeclarationCheckListenersAreRegistered(): void {
		$context = new RecordingRegistrationContext();
		SearchRegistrar::register(context: $context);

		$this->assertSame(
			[
				['event' => SchemaDeclarationChecksInterface::class, 'listener' => AggregationDeclarationCheckListener::class],
				['event' => SchemaDeclarationChecksInterface::class, 'listener' => UniqueHintDeclarationCheckListener::class],
			],
			array_map(static fn (array $r): array => ['event' => $r['event'], 'listener' => $r['listener']], $context->listeners)
		);
	}//end testTheDeclarationCheckListenersAreRegistered()

	/**
	 * The placeholder resolver and the property search profile count to Core, so
	 * Search no longer binds them; Core's own map does.
	 *
	 * @return void
	 */
	public function testSearchNoLongerBindsThePlaceholdersOrTheSearchProfile(): void {
		$this->assertArrayNotHasKey(FilterPlaceholdersInterface::class, SearchRegistrar::bindings());
		$this->assertArrayNotHasKey(PlaceholderResolverInterface::class, SearchRegistrar::bindings());
		$this->assertArrayNotHasKey(PropertySearchProfileInterface::class, SearchRegistrar::bindings());
	}//end testSearchNoLongerBindsThePlaceholdersOrTheSearchProfile()

	/**
	 * register() also registers the objects provider for unified search, once:
	 * Search registers its own provider, so Application names no Search provider class.
	 *
	 * @return void
	 */
	public function testRegistersTheObjectsSearchProvider(): void {
		$context = new RecordingRegistrationContext();
		SearchRegistrar::register(context: $context);

		$this->assertSame([\OCA\OpenRegister\Search\ObjectsProvider::class], $context->searchProviders);
	}//end testRegistersTheObjectsSearchProvider()
}//end class
