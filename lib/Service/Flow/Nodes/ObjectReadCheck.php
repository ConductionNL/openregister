<?php

/**
 * Whether an account may read an object, with the object's schema looked up for the check.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectReadRightsInterface;
use OCP\IUser;

/**
 * Asks the read rights about an object under its own schema.
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
 */
class ObjectReadCheck {

	/**
	 * Constructor.
	 *
	 * @param ObjectReadRightsInterface $read    Answers whether an account may read an object.
	 * @param SchemaMapperInterface     $schemas Loads an object's schema for the check.
	 */
	public function __construct(
		private readonly ObjectReadRightsInterface $read,
		private readonly SchemaMapperInterface $schemas,
	) {
	}//end __construct()

	/**
	 * Whether the account may read the object.
	 *
	 * @param IUser        $reader The account.
	 * @param ObjectEntity $object The object.
	 *
	 * @return bool True when the account holds `read` on the object.
	 *
	 * @throws \Throwable When the schema cannot be loaded or the check cannot be made.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
	 */
	public function mayRead(IUser $reader, ObjectEntity $object): bool {
		$schema = $this->schemas->find((string)$object->getSchema());

		return $this->read->mayRead(userId: $reader->getUID(), object: $object, schema: $schema);
	}//end mayRead()
}//end class
