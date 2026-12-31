<?php

/**
 * OpenRegister object relations update right
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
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

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\ObjectReadAccessInterface;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionCheckInterface;

/**
 * Asks the update right of an object before a relation row is written onto it or withdrawn from it.
 *
 * @spec openspec/specs/referential-integrity/spec.md
 */
final class ObjectRelationsUpdateRight {
	/**
	 * Constructor.
	 *
	 * @param ObjectReadAccessInterface $access      Resolves the schema an object lives in.
	 * @param PermissionCheckInterface  $permissions Asks the object's update right.
	 */
	public function __construct(
		private readonly ObjectReadAccessInterface $access,
		private readonly PermissionCheckInterface $permissions,
	) {
	}//end __construct()

	/**
	 * Whether the caller holds the update right on the object.
	 *
	 * @param ObjectEntity $object The object a relation row hangs off.
	 *
	 * @return bool True when the caller may update it.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	public function allows(ObjectEntity $object): bool {
		$schema = $this->access->schemaOf(object: $object);

		return $schema !== null && $this->permissions->hasPermission(ask: self::updateAsk(schema: $schema, object: $object));
	}//end allows()

	/**
	 * The update-right question for an object, asked for the current user.
	 *
	 * @param Schema       $schema The schema the object lives in.
	 * @param ObjectEntity $object The object a relation row hangs off.
	 *
	 * @return PermissionAsk
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	private static function updateAsk(Schema $schema, ObjectEntity $object): PermissionAsk {
		$ask = new PermissionAsk(schema: $schema, action: 'update');

		return $ask->askedBy(userId: null, objectOwner: $object->getOwner())->about(object: $object, register: null);
	}//end updateAsk()
}//end class
