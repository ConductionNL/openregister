<?php

/**
 * EntityNarrowing: the announced entity as the class its event carries.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Registers
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Registers;

use InvalidArgumentException;

/**
 * Refuses an announced entity that is not of the class its event carries.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
 */
final class EntityNarrowing {
	/**
	 * The entity as the class its event carries, refused when a caller passed another class.
	 *
	 * @param E $entity The entity a mapper announced.
	 * @param class-string<T> $class The class or Kernel contract the event carries.
	 *
	 * @return T&E
	 *
	 * @throws InvalidArgumentException When the entity is not of that class.
	 *
	 * @template E of object
	 * @template T of object
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
	 */
	public function narrow(object $entity, string $class): object {
		if ($entity instanceof $class === false) {
			throw new InvalidArgumentException('Expected ' . $class . ', got ' . get_class($entity) . '.');
		}

		return $entity;
	}//end narrow()
}//end class
