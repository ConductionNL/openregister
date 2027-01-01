<?php

/**
 * OpenRegister Sync Object Rights
 *
 * Whether the caller may change the object a sync record is linked to.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sync
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-sync-harvesting/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sync;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionCheckInterface;
use Throwable;

/**
 * Asks the caller's update right on a linked object, or the create right in the target schema.
 *
 * @spec openspec/specs/data-sync-harvesting/spec.md
 */
class SyncObjectRights {

	/**
	 * Constructor.
	 *
	 * @param PermissionCheckInterface $permissions Answers whether the caller may change an object.
	 * @param SchemaMapperInterface    $schemas     The schema an object's rights are read from.
	 */
	public function __construct(
		private readonly PermissionCheckInterface $permissions,
		private readonly SchemaMapperInterface $schemas,
	) {
	}//end __construct()

	/**
	 * Whether the caller may update the local object, or create one in the target schema when there is none.
	 *
	 * Fails closed: a right that cannot be asked is a right not held.
	 *
	 * @param Source            $source The source.
	 * @param ObjectEntity|null $local  The local object.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/data-sync-harvesting/spec.md
	 */
	public function mayChange(Source $source, ?ObjectEntity $local): bool {
		try {
			if ($local === null) {
				return $this->permissions->hasPermission(
					ask: new PermissionAsk(schema: $this->schemas->find(id: (string)$source->getTargetSchema()), action: 'create')
				);
			}

			return $this->permissions->hasPermission(ask: $this->updateAsk(local: $local));
		} catch (Throwable) {
			return false;
		}
	}//end mayChange()

	/**
	 * The permission question for updating an existing local object, asked on behalf of its owner.
	 *
	 * @param ObjectEntity $local The local object.
	 *
	 * @return PermissionAsk The question.
	 */
	private function updateAsk(ObjectEntity $local): PermissionAsk {
		return (new PermissionAsk(schema: $this->schemas->find(id: (int)$local->getSchema()), action: 'update'))
			->askedBy(userId: null, objectOwner: $local->getOwner())
			->about(object: $local, register: null);
	}//end updateAsk()
}//end class
