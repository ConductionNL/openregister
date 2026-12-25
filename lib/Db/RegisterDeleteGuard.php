<?php

/**
 * The check that a register may be deleted.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use OCA\OpenRegister\Db\MagicMapper\StatisticsScope;
use OCA\OpenRegister\Exception\ValidationException;
use OCP\AppFramework\Db\Entity;
use Psr\Container\ContainerInterface;

/**
 * Refuses deleting a register that still has objects attached.
 *
 * The object statistics come from the magic mapper, read from the container
 * at delete time only.
 *
 * @spec exclude moved unchanged out of RegisterMapper::delete(), which predates spec traceability
 */
final class RegisterDeleteGuard {

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The container the magic mapper is read from.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * Refuse deleting a register that still has objects attached.
	 *
	 * @param Entity $entity The register being deleted.
	 *
	 * @return void
	 *
	 * @throws ValidationException When objects are still attached.
	 *
	 * @spec exclude moved unchanged out of RegisterMapper::delete(), which predates spec traceability
	 */
	public function assertNoObjectsAttached(Entity $entity): void {
		$registerId = $entity->id;
		if (method_exists($entity, 'getId') === true) {
			$registerId = $entity->getId();
		}

		$objectEntityMapper = $this->container->get(MagicMapperInterface::class);
		$stats = $objectEntityMapper->getStatistics(scope: new StatisticsScope(registerId: $registerId));
		if (($stats['total'] ?? 0) > 0) {
			throw new ValidationException(message: 'Cannot delete register: objects are still attached.');
		}
	}//end assertNoObjectsAttached()
}//end class
