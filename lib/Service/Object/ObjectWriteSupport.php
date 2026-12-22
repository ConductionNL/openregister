<?php

/**
 * ObjectWriteSupport: the small guards and claims ObjectWrites needs.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\EmptyPropertyClaim;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSaveGuards;
use UnexpectedValueException;

/**
 * Holds the pieces of ObjectWrites that name types the facade itself does not need.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
final class ObjectWriteSupport {

	/**
	 * The object a mapper returned, or a failure when it returned something else.
	 *
	 * @param mixed $stored What the mapper returned.
	 *
	 * @return ObjectEntity The stored object.
	 *
	 * @throws UnexpectedValueException When the mapper returns no object entity.
	 */
	public function requireObject(mixed $stored): ObjectEntity {
		if ($stored instanceof ObjectEntity === false) {
			throw new UnexpectedValueException('The object mapper stored something other than an object.');
		}

		return $stored;
	}//end requireObject()

	/**
	 * The guards of a save that skips RBAC and multitenancy.
	 *
	 * @return ObjectSaveGuards The guards.
	 */
	public function unscopedGuards(): ObjectSaveGuards {
		return new ObjectSaveGuards(rbac: false, multitenancy: false);
	}//end unscopedGuards()

	/**
	 * Take the request-scoped claim on one empty property.
	 *
	 * @param string $uuid     The object's uuid.
	 * @param string $property The property the write fills.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) EmptyPropertyClaim is the request-scoped claim the mapper reads.
	 */
	public function hold(string $uuid, string $property): void {
		EmptyPropertyClaim::hold(uuid: $uuid, property: $property);
	}//end hold()

	/**
	 * Drop the claim the object holds.
	 *
	 * @param string $uuid The object's uuid.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) EmptyPropertyClaim is the request-scoped claim the mapper reads.
	 */
	public function release(string $uuid): void {
		EmptyPropertyClaim::consume(uuid: $uuid);
	}//end release()
}//end class
