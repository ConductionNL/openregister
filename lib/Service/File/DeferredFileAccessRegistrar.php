<?php

/**
 * DeferredFileAccessRegistrar
 *
 * This file is part of the OpenRegister app for Nextcloud.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFileRecordsInterface;
use OCA\OpenRegister\Service\Object\CacheHandlerInterface;
use OCA\OpenRegister\Service\Object\Collaborators\ObjectStorageServices;
use OCA\OpenRegister\Service\Object\RenderFileSources;
use OCA\OpenRegister\Service\ObjectSource\ObjectSourceRegistry;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\SystemTag\ISystemTagManager;
use OCP\SystemTag\ISystemTagObjectMapper;
use Psr\Container\ContainerInterface;

/**
 * Wires the two holders of FileService's folder access and file lookup to DeferredFileAccess.
 *
 * ObjectService's storage bundle and the renderer's file sources are built on every objects request; with
 * FileService behind them it was built too, while only a save and the rendering of an object's files use it.
 *
 * @spec openspec/specs/objects-crud/spec.md
 */
final class DeferredFileAccessRegistrar {

	/**
	 * Register both holders.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	public static function register(IRegistrationContext $context): void {
		$context->registerService(ObjectStorageServices::class, self::storage(...));
		$context->registerService(RenderFileSources::class, self::renderFiles(...));
	}//end register()

	/**
	 * ObjectService's storage bundle, with folder access through DeferredFileAccess.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return ObjectStorageServices
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	public static function storage(ContainerInterface $container): ObjectStorageServices {
		return new ObjectStorageServices(
			fileService: new DeferredFileAccess(container: $container),
			cacheHandler: $container->get(CacheHandlerInterface::class),
			objectSourceRegistry: $container->get(ObjectSourceRegistry::class)
		);
	}//end storage()

	/**
	 * The renderer's file sources, with the file lookup through DeferredFileAccess.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return RenderFileSources
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	public static function renderFiles(ContainerInterface $container): RenderFileSources {
		return new RenderFileSources(
			fileMapper: $container->get(ObjectFileRecordsInterface::class),
			fileService: new DeferredFileAccess(container: $container),
			systemTagManager: $container->get(ISystemTagManager::class),
			systemTagMapper: $container->get(ISystemTagObjectMapper::class)
		);
	}//end renderFiles()
}//end class
