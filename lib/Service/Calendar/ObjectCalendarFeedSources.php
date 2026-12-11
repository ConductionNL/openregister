<?php

/**
 * OpenRegister ObjectCalendarFeedSources
 *
 * The stores the object calendar feed reads from.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Calendar
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Calendar;

use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Search\SavedViewsInterface;
use OCP\IUserManager;
use Psr\Container\ContainerInterface;

/**
 * The stores the object calendar feed reads from.
 *
 * Groups collaborators of {@see ObjectCalendarFeedService} so its constructor stays small;
 * the container autowires it.
 *
 * @spec openspec/specs/calendar-provider/spec.md
 */
final class ObjectCalendarFeedSources {

	/**
	 * The object search path, resolved on first use.
	 *
	 * @var ObjectOperationsInterface|null
	 */
	private ?ObjectOperationsInterface $objects = null;

	/**
	 * Bundle the collaborators.
	 *
	 * The object service comes from the container on first use, not here:
	 * the platform calendar provider holds the feed, and Nextcloud builds
	 * every calendar provider on every calendar listing. Building the object
	 * service is ~10 ms of construction; only rendering a feed or searching
	 * a calendar's events needs it.
	 *
	 * @param ContainerInterface    $container   Resolves the object search path, RBAC included.
	 * @param SchemaMapperInterface $schemas     The schema store.
	 * @param SavedViewsInterface   $views       The saved views, through the Search port.
	 * @param IUserManager          $userManager Resolves the principal a token names.
	 *
	 * @spec openspec/specs/calendar-provider/spec.md
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		public readonly SchemaMapperInterface $schemas,
		public readonly SavedViewsInterface $views,
		public readonly IUserManager $userManager,
	) {
	}//end __construct()

	/**
	 * The object search path, RBAC included.
	 *
	 * @return ObjectOperationsInterface The object operations.
	 *
	 * @spec openspec/specs/calendar-provider/spec.md
	 */
	public function objects(): ObjectOperationsInterface {
		return $this->objects ??= $this->container->get(ObjectOperationsInterface::class);
	}//end objects()
}//end class
