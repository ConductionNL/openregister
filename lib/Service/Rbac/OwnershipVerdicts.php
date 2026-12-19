<?php

/**
 * OpenRegister ownership verdicts
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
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

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use Throwable;

/**
 * Whether the rules admit the caller to edit or to `assign` a record, asked of the one evaluator.
 *
 * Every verdict fails closed: one that could not be reached is not a yes. The
 * warnings keep the ownership service's prefix, so the logs read as before.
 *
 * @spec openspec/specs/object-ownership/spec.md
 */
final class OwnershipVerdicts {
	/**
	 * Bundle the collaborators.
	 *
	 * @param OwnershipGuards $guards The acting user and the permission rules.
	 * @param OwnershipLog    $log    Where a verdict that could not be reached is noted.
	 */
	public function __construct(
		private readonly OwnershipGuards $guards,
		private readonly OwnershipLog $log,
	) {
	}//end __construct()

	/**
	 * Whether the rules admit this caller to edit this record.
	 *
	 * Asked of {@see PermissionHandlerInterface} rather than answered here, so a takeover
	 * is governed by the same verdict an ordinary edit is — including the private
	 * scope, the owning group and any deny rule.
	 *
	 * @param Schema       $schema The record's schema.
	 * @param ObjectEntity $object The record.
	 *
	 * @return bool True when the caller may edit it.
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	public function mayEdit(Schema $schema, ObjectEntity $object): bool {
		try {
			return $this->granted(ask: new PermissionAsk(schema: $schema, action: 'update'), object: $object);
		} catch (Throwable $e) {
			$this->warn(
				message: '[ObjectOwnershipService] Could not decide whether the caller may edit; refusing',
				error: $e
			);
			return false;
		}
	}//end mayEdit()

	/**
	 * Require that a caller who is neither the system nor an administrator holds `assign` on the record itself.
	 *
	 * @param OwnedRecord $record The record being assigned.
	 *
	 * @throws NotAuthorizedException When nobody declared `assign` there, or the rules refuse it to the caller.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md
	 */
	public function requireAssignOnRecord(OwnedRecord $record): void {
		// Where nobody declared `assign`, the refusal is the one callers have
		// always had: the right is still an administrator's.
		$signedIn = ($this->guards->userSession->getUser() !== null);
		if ($signedIn === false || $this->assignDeclared(schema: $record->schema, object: $record->object) === false) {
			throw new NotAuthorizedException(
				message: 'Only an administrator may assign a record to somebody else'
			);
		}

		if ($this->mayAssign(schema: $record->schema, object: $record->object) === false) {
			throw new NotAuthorizedException(
				message: 'Only an administrator, or somebody holding assign on this record, may assign it to somebody else'
			);
		}
	}//end requireAssignOnRecord()

	/**
	 * Whether the rules admit the caller to `assign` on a record.
	 *
	 * Only a block that DECLARES `assign` (on the schema, or on the object, which
	 * replaces the schema's key; {@see assignDeclared()}) can admit anybody: an
	 * absent or empty `assign` leaves it to administrators. Without that, a schema with no block, which
	 * the rule chain treats as open, would hand every caller the right to give
	 * records away. A declared verb is then decided by the one evaluator, so
	 * denies, private scopes and object grants apply as for every other verb.
	 *
	 * @param Schema       $schema The record's schema.
	 * @param ObjectEntity $object The record.
	 *
	 * @return bool True when `assign` is declared and the caller holds it; false otherwise, and on any error.
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md
	 */
	public function mayAssign(Schema $schema, ObjectEntity $object): bool {
		if ($this->assignDeclared(schema: $schema, object: $object) === false) {
			return false;
		}

		try {
			return $this->granted(ask: new PermissionAsk(schema: $schema, action: 'assign'), object: $object);
		} catch (Throwable $e) {
			$this->warn(
				message: '[ObjectOwnershipService] Could not decide whether the caller may assign; refusing',
				error: $e
			);
			return false;
		}
	}//end mayAssign()

	/**
	 * The evaluator's verdict on one verb for the caller on one record.
	 *
	 * @param PermissionAsk $ask    The schema and the verb.
	 * @param ObjectEntity  $object The record.
	 *
	 * @return bool
	 */
	private function granted(PermissionAsk $ask, ObjectEntity $object): bool {
		return $this->guards->permissions->hasPermission(
			ask: $ask->askedBy(userId: null, objectOwner: $object->getOwner())->about(object: $object, register: null)
		);
	}//end granted()

	/**
	 * Whether the record's cascaded authorization block declares `assign`.
	 *
	 * @param Schema       $schema The record's schema.
	 * @param ObjectEntity $object The record.
	 *
	 * @return bool True when `assign` names at least one rule; false when absent, empty, malformed or unreadable.
	 */
	private function assignDeclared(Schema $schema, ObjectEntity $object): bool {
		try {
			$authorization = $this->guards->permissions->resolveAuthorization(schema: $schema, object: $object);
		} catch (Throwable $e) {
			$this->warn(
				message: '[ObjectOwnershipService] Could not read the authorization block; assign stays with administrators',
				error: $e
			);
			return false;
		}

		$declared = ($authorization['assign'] ?? null);

		return is_array($declared) === true && $declared !== [];
	}//end assignDeclared()

	/**
	 * Log a verdict that could not be reached, with this file and line in its context.
	 *
	 * @param string    $message The message.
	 * @param Throwable $error   Why no verdict was reached.
	 *
	 * @return void
	 */
	private function warn(string $message, Throwable $error): void {
		$this->log->logger->warning(
			message: $message,
			context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $error->getMessage()]
		);
	}//end warn()
}//end class
