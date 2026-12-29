<?php

/**
 * SearchRegistrar: container registrations of the Search component.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Search
 * @package  OCA\OpenRegister\Search
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search;

use OCA\OpenRegister\Kernel\Contracts\Core\SchemaDeclarationChecksInterface;
use OCA\OpenRegister\Listener\UniqueHintDeclarationCheckListener;
use OCA\OpenRegister\Search\Listener\AggregationDeclarationCheckListener;
use OCA\OpenRegister\Search\Service\VectorizationService;
use OCA\OpenRegister\Search\Service\VectorizationServiceInterface;
use OCA\OpenRegister\Search\Service\Vectorization\VectorEmbeddingsInterface;
use OCA\OpenRegister\Service\Vectorization\Strategies\FileVectorizationStrategyInterface;
use OCA\OpenRegister\Service\Vectorization\Strategies\ObjectVectorizationStrategyInterface;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Compat\DirectServiceAliases;


/**
 * The wiring behind SearchRegistrar.
 *
 * SearchRegistrar keeps the public entry points and delegates each of them here.
 *
 * Registers the services of the Search component that the container cannot
 * autowire, and binds the interfaces other components type against.
 */
final class SearchWiring {

	/**
	 * The file of interface => the class bound to it.
	 */
	public const MAP_FILE = __DIR__ . '/search-wiring-bindings.json';

	/**
	 * The decoded pairs, read once per process.
	 *
	 * @var array<class-string, class-string>|null
	 */
	private static ?array $pairs = null;

	/**
	 * The interfaces callers outside the component type against, bound to their class.
	 *
	 * Read here rather than through BindingMap, which counts to Configuration:
	 * Search comes before Configuration in the area order and may not use it.
	 *
	 * @return array<class-string, class-string>
	 *
	 * @spec exclude Container wiring; no behaviour of its own.
	 */
	public static function bindings(): array {
		return self::$pairs ??= json_decode((string) file_get_contents(self::MAP_FILE), true, 2, JSON_THROW_ON_ERROR);
	}//end bindings()

	/**
	 * Register the Search component's services and its schema-save listener.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec exclude Container wiring; no behaviour of its own.
	 */
	public static function register(IRegistrationContext $context): void {
		$context->registerService(VectorizationService::class, self::buildVectorizationService(...));

		(new DirectServiceAliases())->aliasAll(context: $context, bindings: self::bindings());

		// The aggregations declaration check runs inside the schema save, in the
		// AGGREGATIONS slot of SchemaDeclarationOrder the mapper keeps for it.
		$context->registerEventListener(SchemaDeclarationChecksInterface::class, AggregationDeclarationCheckListener::class);

		// The unique-hint declaration check runs inside the schema save, in its slot of SchemaDeclarationOrder.
		$context->registerEventListener(SchemaDeclarationChecksInterface::class, UniqueHintDeclarationCheckListener::class);
	}//end register()

	/**
	 * Build the VectorizationService with the file and object strategies.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return VectorizationServiceInterface
	 */
	private static function buildVectorizationService(ContainerInterface $container): VectorizationServiceInterface {
		$service = new VectorizationService(
			vectorService: $container->get(VectorEmbeddingsInterface::class),
			logger: $container->get(LoggerInterface::class)
		);

		$service->registerStrategy('file', $container->get(FileVectorizationStrategyInterface::class));
		$service->registerStrategy('object', $container->get(ObjectVectorizationStrategyInterface::class));

		return $service;
	}//end buildVectorizationService()
}//end class
