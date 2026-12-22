<?php

/**
 * Interface => service map of the Files area for the contracts FileService answers.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Kernel\Contracts\Core\EntityFolderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\FileNodeLookupInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFolderAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFolderLookupInterface;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCA\OpenRegister\Kernel\Compat\DirectServiceAliases;

/**
 * Binds FileService's own contracts and the role ports it implements, inside the Files area.
 *
 * An alias resolves to the class's own shared instance, so a caller that
 * injects any of these interfaces and one that injects the class by name get
 * the same object. FilesRegistrar registers this map.
 *
 * @spec exclude Container wiring; no behaviour of its own.
 */
final class FilesServiceBindings {

	/**
	 * The interfaces callers type against, bound to FileService.
	 *
	 * @var array<class-string, class-string>
	 */
	public const BINDINGS = [
		EntityFolderInterface::class       => FileService::class,
		FileFolderServiceInterface::class  => FileService::class,
		FileHandlerSupportInterface::class => FileService::class,
		FileNodeLookupInterface::class     => FileService::class,
		FileReaderInterface::class         => FileService::class,
		FileServiceInterface::class        => FileService::class,
		FileWriterInterface::class         => FileService::class,
		ObjectFolderAccessInterface::class => FileService::class,
		ObjectFolderLookupInterface::class => FileService::class,
	];

	/**
	 * Register every binding with the app container.
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 *
	 * @spec exclude Container wiring; no behaviour of its own.
	 */
	public static function register(IRegistrationContext $context): void {
		(new DirectServiceAliases())->aliasAll(context: $context, bindings: self::BINDINGS);
	}//end register()
}//end class
