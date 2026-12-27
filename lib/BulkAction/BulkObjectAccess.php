<?php

/**
 * OpenRegister bulk object access
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BulkAction
 * @package  OCA\OpenRegister\BulkAction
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

namespace OCA\OpenRegister\BulkAction;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\IUser;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * How a bulk action reaches the member it works on: the member's schema, the
 * object write (or a run as the job's actor), and the log a failed write goes to.
 *
 * Shared by ApplyRuleAction, RestorePriorValuesAction, RunActionAction and
 * TransitionAction (ADR-011 Rule 4). It holds no guard: a schema read states
 * its own `_rbac` and `_multitenancy` flags at the call, and schemaOf() reads
 * only declarations, leaving the actor's rights to the action.
 *
 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-selections-run-per-object-and-large-selections-become-a-bulk-job
 */
final class BulkObjectAccess {

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objects Writes the member, or runs a call as the job's actor.
	 * @param SchemaMapperInterface     $schemas Reads the member's schema.
	 * @param LoggerInterface           $logger  Where a failed write is logged.
	 */
	public function __construct(
		public readonly ObjectOperationsInterface $objects,
		public readonly SchemaMapperInterface $schemas,
		public readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The schema of a selected object, read without RBAC or multitenancy.
	 *
	 * Only the schema's declarations are read; the action itself checks the
	 * actor's rights on the member. A schema that cannot be read answers null.
	 *
	 * @param ObjectEntity $object The selected object.
	 *
	 * @return Schema|null The schema, or null when it cannot be read.
	 *
	 * @spec openspec/changes/archive/2026-12-05-records-bulk-transition/specs/object-lifecycle/spec.md#requirement-a-bulk-job-can-move-selected-records-through-one-lifecycle-action
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-selections-run-per-object-and-large-selections-become-a-bulk-job
	 */
	public function schemaOf(ObjectEntity $object): ?Schema {
		try {
			return $this->schemas->find((string)$object->getSchema(), _multitenancy: false, _rbac: false);
		} catch (Throwable) {
			return null;
		}

	}//end schemaOf()

	/**
	 * Run a call as the bulk run's actor, or as the current user when there is none.
	 *
	 * @param IUser|null $actor The actor the bulk run acts for.
	 * @param callable   $call  The call, answering an array.
	 *
	 * @return array<mixed> What the call answered.
	 *
	 * @spec openspec/changes/archive/2026-12-05-records-bulk-transition/specs/object-lifecycle/spec.md#requirement-a-bulk-job-can-move-selected-records-through-one-lifecycle-action
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-selections-run-per-object-and-large-selections-become-a-bulk-job
	 */
	public function asActor(?IUser $actor, callable $call): array {
		if ($actor === null) {
			return $call();
		}

		return $this->objects->runAs($actor, $call);

	}//end asActor()
}//end class
