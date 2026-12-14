<?php

/**
 * OpenRegister Object Preview Sources
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Reference
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Reference;

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\AppDeepLinksInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use Psr\Container\ContainerInterface;

/**
 * Where an object preview reads from: the object, its deep link, and its schema and register names.
 *
 * @spec openspec/changes/schema-scoped-smart-picker/design.md#d1
 */
final class ObjectPreviewSources {

	/**
	 * The object service, resolved on the first object fetch.
	 *
	 * @var ObjectOperationsInterface|null
	 */
	private ?ObjectOperationsInterface $objectService = null;

	/**
	 * Bundle the collaborators.
	 *
	 * The object service comes from the container on first use, not here:
	 * the formatter that holds these sources is built with OpenRegister's
	 * search provider, which Nextcloud constructs for unified-search requests
	 * that ask for other providers, and the object service is ~11 ms of
	 * construction. Only a preview that fetches its object needs it.
	 *
	 * @param ContainerInterface      $container        Resolves the object service that fetches the referenced object.
	 * @param AppDeepLinksInterface   $deepLinkRegistry Resolves consuming-app URLs and icons (Integrations answers it).
	 * @param SchemaMapperInterface   $schemaMapper     Resolves schema names and icons.
	 * @param RegisterMapperInterface $registerMapper   Resolves register names.
	 *
	 * @spec openspec/changes/schema-scoped-smart-picker/design.md#d1
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		public readonly AppDeepLinksInterface $deepLinkRegistry,
		public readonly SchemaMapperInterface $schemaMapper,
		public readonly RegisterMapperInterface $registerMapper,
	) {
	}//end __construct()

	/**
	 * Fetches the referenced object.
	 *
	 * @return ObjectOperationsInterface The object service.
	 *
	 * @spec openspec/changes/schema-scoped-smart-picker/design.md#d1
	 */
	public function objectService(): ObjectOperationsInterface {
		return $this->objectService ??= $this->container->get(ObjectOperationsInterface::class);
	}//end objectService()
}//end class
