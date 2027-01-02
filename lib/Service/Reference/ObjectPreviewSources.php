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
use OCA\OpenRegister\Service\Reference\AppRoute\AppRouteObjects;
use OCA\OpenRegister\Service\Reference\AppRoute\AppRoutePageCards;
use OCP\IUser;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;

/**
 * Where an object preview reads from: the object, its deep link, and its schema and register names.
 *
 * @spec openspec/specs/schema-scoped-reference-providers/spec.md
 */
final class ObjectPreviewSources {

	/**
	 * The object service, resolved on the first object fetch.
	 *
	 * @var ObjectOperationsInterface|null
	 */
	private ?ObjectOperationsInterface $objectService = null;

	/**
	 * The app route resolver, resolved lazily.
	 *
	 * @var AppRouteObjects|null
	 */
	private ?AppRouteObjects $appRouteObjects = null;

	/**
	 * The page card builder, resolved lazily.
	 *
	 * @var AppRoutePageCards|null
	 */
	private ?AppRoutePageCards $appRoutePageCards = null;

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
	 * @spec openspec/specs/schema-scoped-reference-providers/spec.md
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
	 * @spec openspec/specs/schema-scoped-reference-providers/spec.md
	 */
	public function objectService(): ObjectOperationsInterface {
		return $this->objectService ??= $this->container->get(ObjectOperationsInterface::class);
	}//end objectService()

	/**
	 * Resolves links into other apps' routes, built on first use like the object service.
	 *
	 * Null when the container cannot provide it (Nextcloud's container can build any existing class;
	 * a test container that holds only the object service cannot).
	 *
	 * @return AppRouteObjects|null The app route resolver, or null.
	 *
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md
	 */
	public function appRouteObjects(): ?AppRouteObjects {
		if ($this->appRouteObjects === null && $this->container->has(AppRouteObjects::class) === true) {
			$this->appRouteObjects = $this->container->get(AppRouteObjects::class);
		}

		return $this->appRouteObjects;
	}//end appRouteObjects()

	/**
	 * Builds the page cards of links into apps' pages, built on first use like the object service.
	 *
	 * @return AppRoutePageCards|null The page card builder, or null when the container cannot provide it.
	 *
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md
	 */
	public function appRoutePageCards(): ?AppRoutePageCards {
		if ($this->appRoutePageCards === null && $this->container->has(AppRoutePageCards::class) === true) {
			$this->appRoutePageCards = $this->container->get(AppRoutePageCards::class);
		}

		return $this->appRoutePageCards;
	}//end appRoutePageCards()

	/**
	 * The viewer, or null for an anonymous visitor.
	 *
	 * @return IUser|null The signed-in user.
	 *
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md
	 */
	public function viewer(): ?IUser {
		if ($this->container->has(IUserSession::class) === false) {
			return null;
		}

		return $this->container->get(IUserSession::class)->getUser();
	}//end viewer()
}//end class
