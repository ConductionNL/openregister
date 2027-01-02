<?php

/**
 * Whether the actor of a bulk job may write one member.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\BulkJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bulk-action-jobs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\BulkJob;

use OCA\OpenRegister\BulkAction\BulkActionOutcomeInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionCheckInterface;

/**
 * The write rule of a bulk job: the update rule on a member's schema.
 *
 * A member the actor may not write is a refusal naming the rule that
 * refused it, never a skip (D-3). A member whose schema cannot be resolved
 * is refused too, because no write rule could be read.
 *
 * @spec openspec/specs/bulk-action-jobs/spec.md
 */
class BulkJobWriteRule {

	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface    $schemas     Schema lookup for the access check.
	 * @param PermissionCheckInterface $permissions Per-object access checks.
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemas,
		private readonly PermissionCheckInterface $permissions,
	) {
	}//end __construct()

	/**
	 * The refusal for an object the actor may not write, or null.
	 *
	 * An object the actor may not write is reported as refused, with the rule
	 * that refused it, never as a skip (D-3).
	 *
	 * @param ObjectEntity $object The object.
	 * @param string $actorUid The actor's uid.
	 *
	 * @return BulkActionOutcomeInterface|null The refusal, or null when the write is allowed.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	public function refusalFor(ObjectEntity $object, string $actorUid): ?BulkActionOutcomeInterface {
		$schema = $this->schemaOf(object: $object);
		if ($schema === null) {
			return new BulkJobRefusal(rule: 'the schema of this object could not be resolved, so no write rule could be read');
		}

		$allowed = $this->permissions->hasPermission(
			ask: (new PermissionAsk(schema: $schema, action: 'update'))
				->askedBy(userId: $actorUid, objectOwner: $object->getOwner())
				->about(object: $object, register: null)
		);

		if ($allowed === true) {
			return null;
		}

		return $this->deniedRefusal(schema: $schema, actorUid: $actorUid);
	}//end refusalFor()

	/**
	 * The refusal naming the schema whose update rule leaves the actor out.
	 *
	 * @param Schema $schema   The schema of the object.
	 * @param string $actorUid The actor's uid.
	 *
	 * @return BulkJobRefusal The refusal.
	 */
	private function deniedRefusal(Schema $schema, string $actorUid): BulkJobRefusal {
		return new BulkJobRefusal(
			rule: "the update rule on schema '".$schema->getTitle()."' does not include ".$actorUid
		);
	}//end deniedRefusal()

	/**
	 * The schema of an object, or null when it cannot be resolved.
	 *
	 * @param ObjectEntity $object The object
	 *
	 * @return Schema|null The schema
	 */
	private function schemaOf(ObjectEntity $object): ?Schema {
		try {
			return $this->schemas->find($object->getSchema());
		} catch (\Throwable $exception) {
			return null;
		}
	}//end schemaOf()
}//end class
