<?php

/**
 * Object ownership service — who owns a record, and how it changes hands.
 *
 * A record has one named owner and may have one owning GROUP. The owner is
 * derived from the acting user when the record is created and is never taken
 * from the request body ({@see \OCA\OpenRegister\Service\Object\SaveObject}),
 * so ownership cannot be claimed by a caller: it is granted by this service,
 * under a check, and recorded.
 *
 * WHY THIS IS A SERVICE OF ITS OWN. The owner column is not writable through an
 * object save, and that is deliberate — a caller who can set the owner can grant
 * itself edit rights on somebody else's record. So the three legitimate ways the
 * owner changes each need their own checked entry point:
 *
 *  1. A COLLEAGUE TAKES IT OVER themselves ({@see claim()}), with no
 *     administrator involved. Anybody the rules already admit to EDIT the record
 *     may take it: the handover gives them nothing they did not already have, it
 *     only says out loud who is now answerable for it.
 *  2. An ADMINISTRATOR REASSIGNS one record or many ({@see assign()},
 *     {@see reassign()}), which is what a departure looks like in practice.
 *  3. The owner (or an administrator) names the OWNING GROUP
 *     ({@see setOwnerGroup()}), after which every member of that group edits the
 *     record on the same terms as the named owner.
 *
 * THE PREVIOUS OWNER IS TOLD. GPP-Woo's own manual warns that its handover is
 * silent, and a record leaving your hands without a word is how a publication
 * stops being anybody's responsibility. Every transfer notifies the person who
 * held it, and the notification names who took it.
 *
 * EVERY TRANSFER IS RECORDED, as its own typed audit action rather than as an
 * ordinary update, so "who handed this over, and to whom" is a question the trail
 * answers directly. The entry goes through {@see AuditTrailMapper}, which seals
 * it into the hash chain like any other; there is no second log.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/object-ownership/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Kernel\Contracts\Core\OwnershipReassignment;
use InvalidArgumentException;
use OCA\OpenRegister\Db\AuditTrail\AuditedChange;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Service\SystemOperationContext;

/**
 * Checked writes of an object's owner, recorded and announced.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) A checked write needs the
 * session, the groups, the users, the rules, the storage, the trail and the
 * notification; splitting it would scatter one decision over several classes.
 *
 * @spec openspec/specs/object-ownership/spec.md
 */
class ObjectOwnershipService implements ObjectOwnershipServiceInterface {

	/**
	 * The typed audit action one handover writes.
	 *
	 * Its own action rather than `update`, because an auditor asking who handed a
	 * record over cannot find it among every edit the record ever had.
	 *
	 * @var string
	 */
	public const AUDIT_ACTION = 'ownership_handover';

	/**
	 * The audit action of a record handed to the system identity.
	 */
	public const RELEASE_AUDIT_ACTION = 'ownership_release';

	/**
	 * The notification subject the previous owner receives.
	 *
	 * @var string
	 */
	public const NOTIFICATION_SUBJECT = 'object_ownership_changed';

	/**
	 * Reads the child records a handover cascades to.
	 *
	 * @var OwnershipChildReader
	 */
	private readonly OwnershipChildReader $children;

	/**
	 * Tells the previous owner that a record changed hands.
	 *
	 * @var OwnershipHandoverNotifier
	 */
	private readonly OwnershipHandoverNotifier $notifier;

	/**
	 * Writes and audits a record's owning group.
	 *
	 * @var OwnerGroupWriter
	 */
	private readonly OwnerGroupWriter $ownerGroups;

	/**
	 * Whether the rules admit the caller to edit or to assign a record.
	 *
	 * @var OwnershipVerdicts
	 */
	private readonly OwnershipVerdicts $verdicts;

	/**
	 * Who is acting, and what that caller may do.
	 *
	 * @var OwnershipCaller
	 */
	private OwnershipCaller $caller;

	/**
	 * Whether the caller holds a verb on every child a cascade would carry.
	 *
	 * @var OwnershipFamilyRights
	 */
	private OwnershipFamilyRights $family;

	/**
	 * Carries a handover to the children of the record that changed hands.
	 *
	 * @var OwnershipCascader
	 */
	private OwnershipCascader $cascader;

	/**
	 * Reassigns many records to one owner.
	 *
	 * @var OwnershipBulkReassigner
	 */
	private OwnershipBulkReassigner $bulk;

	/**
	 * Tells the previous owner that a record changed hands.
	 *
	 * @var OwnershipPreviousOwnerNotice
	 */
	private OwnershipPreviousOwnerNotice $notice;

	/**
	 * Constructor.
	 *
	 * @param OwnershipGuards  $guards  The acting user, who may name an owning group, and the permission rules.
	 * @param OwnershipSources $sources The principal directory and the object lookup.
	 * @param OwnershipWriters $writers The owner and authorization writes, the sealed trail and the notification.
	 * @param OwnershipLog     $log     Where a transfer is noted and a change of the owning group audited.
	 */
	public function __construct(
		private readonly OwnershipGuards $guards,
		private readonly OwnershipSources $sources,
		private readonly OwnershipWriters $writers,
		private readonly OwnershipLog $log,
	) {
		$this->children = new OwnershipChildReader(sources: $sources, log: $log);
		$this->ownerGroups = new OwnerGroupWriter(sources: $sources, writers: $writers);
		$this->notifier = new OwnershipHandoverNotifier(writers: $writers, log: $log);
		$this->verdicts = new OwnershipVerdicts(guards: $guards, log: $log);
		$this->wire();
	}//end __construct()

	/**
	 * Build the collaborators that work from the ones the constructor made.
	 *
	 * @return void
	 */
	private function wire(): void {
		$this->caller = new OwnershipCaller(guards: $this->guards, sources: $this->sources);
		$this->family = new OwnershipFamilyRights(children: $this->children, verdicts: $this->verdicts);
		$link = new OwnershipTransferLink(
			log: $this->log,
			transfer: fn (OwnedRecord $record, OwnershipHandover $handover): array => $this->transfer(
				record: $record,
				handover: $handover
			)
		);
		$this->cascader = new OwnershipCascader(children: $this->children, link: $link);
		$this->bulk = new OwnershipBulkReassigner(children: $this->children, link: $link);
		$this->notice = new OwnershipPreviousOwnerNotice(notifier: $this->notifier, caller: $this->caller);
	}//end wire()

	/**
	 * Take ownership of one record, as the acting user.
	 *
	 * THE NEW OWNER IS THE ACTING USER AND NOTHING ELSE. There is no parameter
	 * for it, which is the point: a method that accepted one would be a way to
	 * hand a record to somebody who never asked for it, and a way for a caller to
	 * put its own name on a record it may not edit.
	 *
	 * @param OwnedRecord $record The record, its register and schema.
	 * @param ClaimReach  $reach  The record alone, or the record and its owned children.
	 *
	 * @throws NotAuthorizedException When nobody is signed in, or the rules refuse this caller the edit.
	 *
	 * @return array The outcome, as {@see transfer()} describes it.
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	#[\Override]
	public function claim(OwnedRecord $record, ClaimReach $reach = ClaimReach::Record): array {
		$cascade = $reach->cascades();
		$actor   = $this->caller->uid();
		if ($actor === null) {
			throw new NotAuthorizedException(message: 'Sign in to take ownership of a record');
		}

		$this->requireMayClaim(record: $record, cascade: $cascade);

		return $this->transfer(
			record: $record,
			handover: new OwnershipHandover(newOwner: $actor, cascade: $cascade)
		);
	}//end claim()

	/**
	 * Refuse a claim by somebody the rules do not admit to edit the record (or, cascading, its family).
	 *
	 * The rules decide, not this service. Somebody the rules admit to EDIT
	 * the record may take it over, which is what lets a colleague pick up a
	 * publication without an administrator. Somebody they refuse cannot,
	 * because a handover they could perform would hand them the edit rights
	 * the refusal just withheld.
	 *
	 * @param OwnedRecord $record  The record to claim.
	 * @param bool        $cascade Whether the claim carries to the record's children.
	 *
	 * @return void
	 *
	 * @throws NotAuthorizedException When the caller may not edit the record or a child.
	 */
	private function requireMayClaim(OwnedRecord $record, bool $cascade): void {
		if ($this->verdicts->mayEdit(schema: $record->schema, object: $record->object) === false) {
			throw new NotAuthorizedException(
				message: 'Only somebody who may edit this record can take ownership of it'
			);
		}

		if ($cascade === true) {
			$this->family->require(record: $record, action: 'update');
		}
	}//end requireMayClaim()

	/**
	 * Assign one record to a named owner.
	 *
	 * Gated on the `assign` verb, not on editing (ledger row 13.40). An
	 * administrator may always assign. Anybody else may only where the record's
	 * authorization block (the schema's, or the object's own) DECLARES `assign`
	 * and admits them to it. Holding `update` does not imply it: an ordinary
	 * caller may take a record ({@see claim()}) and may not give one away,
	 * because handing a colleague a record they have not accepted makes them
	 * answerable for something they may never see.
	 *
	 * A block that does not name `assign` leaves it to administrators, as
	 * before the verb existed, so an upgraded instance gives nobody a new right
	 * until an administrator writes one. A cascade by a non-administrator needs
	 * `assign` on every child it would carry, checked before anything moves.
	 *
	 * @param OwnedRecord       $record   The record, its register and schema.
	 * @param OwnershipHandover $handover The uid of the new owner and whether the change carries to the record's children.
	 *
	 * @throws NotAuthorizedException When the caller is neither an administrator nor holds `assign` on the record (and, with a cascade, on every child).
	 * @throws InvalidArgumentException When no such user exists.
	 *
	 * @return array The outcome, as {@see transfer()} describes it.
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md
	 */
	#[\Override]
	public function assign(OwnedRecord $record, OwnershipHandover $handover): array {
		$this->requireAssignRight(record: $record, cascade: $handover->cascade);
		$this->caller->requireExistingUser(uid: $handover->newOwner);

		return $this->transfer(record: $record, handover: $handover);
	}//end assign()

	/**
	 * Whether the caller may assign this record to somebody else, by the rule assign() applies.
	 *
	 * @param OwnedRecord $record The record, its register and schema.
	 *
	 * @return bool True when assign() would not refuse the caller.
	 *
	 * @spec openspec/changes/flow-write-owner/specs/flow-object-write-node/spec.md
	 */
	#[\Override]
	public function mayAssign(OwnedRecord $record): bool {
		try {
			$this->requireAssignRight(record: $record, cascade: false);
		} catch (NotAuthorizedException) {
			return false;
		}

		return true;
	}//end mayAssign()

	/**
	 * Hand a stored record to the system identity.
	 *
	 * For repair steps that move records an editor came to own, although the
	 * system should, back to the system. Only a system operation may call it:
	 * a request has no business giving a record away to nobody. One audit entry
	 * per record; a record the system already owns is reported, not written, so
	 * a repeated run records nothing. The previous owner is not notified and
	 * children are not carried.
	 *
	 * @param OwnedRecord $record The record, its register and schema.
	 *
	 * @throws NotAuthorizedException When no system operation is running.
	 * @throws InvalidArgumentException When the record carries no uuid.
	 *
	 * @return array{uuid: string, previousOwner: string|null, newOwner: string, changed: bool}
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	#[\Override]
	public function releaseToSystem(OwnedRecord $record): array {
		if ((new SystemOperationContext())->isActive() === false) {
			throw new NotAuthorizedException(message: 'Only a system operation can hand a record to the system');
		}

		$uuid = self::requireUuid(object: $record->object);

		$system = $this->sources->systemOwner();
		$outcome = ['uuid' => $uuid, 'previousOwner' => $record->previousOwner, 'newOwner' => $system, 'changed' => false];
		if ($record->previousOwner === $system) {
			return $outcome;
		}

		$this->writeSystemOwner(record: $record, system: $system);

		$outcome['changed'] = true;

		return $outcome;
	}//end releaseToSystem()

	/**
	 * Write the system as the record's owner, audit it as a release and log it.
	 *
	 * @param OwnedRecord $record The record, its register and schema; its uuid is known to be set.
	 * @param string      $system The system owner.
	 *
	 * @return void
	 */
	private function writeSystemOwner(OwnedRecord $record, string $system): void {
		$object = $record->object;
		$before = clone $object;
		$this->writeOwnerOf(record: $record, owner: $system);
		$this->writers->auditTrailMapper->createAuditTrail(old: $before, new: $object, action: self::RELEASE_AUDIT_ACTION);

		$this->log->logger->info(
			message: '[ObjectOwnershipService] A record was handed to the system',
			context: ['uuid' => $object->getUuid(), 'previousOwner' => $record->previousOwner]
		);
	}//end writeSystemOwner()

	/**
	 * Write a new owner to the record's row and to the entity in hand.
	 *
	 * @param OwnedRecord $record The record, its register and schema; its uuid is known to be set.
	 * @param string      $owner  The new owner.
	 *
	 * @return void
	 */
	private function writeOwnerOf(OwnedRecord $record, string $owner): void {
		$this->writers->ownerWriter->writeOwner(
			table: new RegisterSchema(register: $record->register, schema: $record->schema),
			assignment: new OwnerAssignment(objectUuid: (string)$record->object->getUuid(), owner: $owner)
		);
		$record->object->setOwner($owner);
	}//end writeOwnerOf()

	/**
	 * The record's uuid; a record with no uuid cannot be addressed.
	 *
	 * Refused rather than cast, because the write is keyed on the uuid: `(string)null` is the empty
	 * string, which is a WHERE clause that matches whatever rows happen to carry an empty uuid
	 * instead of failing.
	 *
	 * @param ObjectEntity $object The record.
	 *
	 * @return string The uuid.
	 *
	 * @throws InvalidArgumentException When the record carries no uuid.
	 */
	private static function requireUuid(ObjectEntity $object): string {
		$uuid = $object->getUuid();
		if ($uuid === null || $uuid === '') {
			throw new InvalidArgumentException('A record with no uuid cannot change hands');
		}

		return $uuid;
	}//end requireUuid()

	/**
	 * Reassign many records to one owner, in one action.
	 *
	 * ONE AUDIT ENTRY PER RECORD, never one for the batch. A single entry for
	 * fifty records cannot be found from any of them: an auditor reading one
	 * record's history would see it change hands with nothing saying so.
	 *
	 * ONE REFUSAL DOES NOT LOSE THE REST. A record that cannot be resolved, or
	 * whose write fails, is reported in `failed` and the remaining records are
	 * still moved — a bulk reassignment that stops halfway leaves an
	 * administrator with no way to know how far it got.
	 *
	 * @param string[]              $identifiers  The records, by uuid, id, slug or uri.
	 * @param OwnershipReassignment $reassignment The new owner and whether the change carries to each record's children.
	 *
	 * @throws NotAuthorizedException When the caller is not an administrator.
	 * @throws InvalidArgumentException When no such user exists, or no record was named.
	 *
	 * @return array{newOwner: string, transferred: array, failed: array, unchanged: array}
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	#[\Override]
	public function reassign(array $identifiers, OwnershipReassignment $reassignment): array {
		$this->caller->requireAdmin();
		$this->caller->requireExistingUser(uid: $reassignment->newOwner);

		if ($identifiers === []) {
			throw new InvalidArgumentException('Name at least one record to reassign');
		}

		return $this->bulk->reassignAll(identifiers: $identifiers, reassignment: $reassignment);
	}//end reassign()

	/**
	 * Name the group that owns one record, or take the owning group away.
	 *
	 * Kept for the apps that call it by class name; setOwnerGroupFor takes the record.
	 *
	 * @param Register     $register The record's register.
	 * @param Schema       $schema   The record's schema.
	 * @param ObjectEntity $object   The record.
	 * @param string|null  $group    The group id, or null to remove the owning group.
	 *
	 * @throws NotAuthorizedException When the caller is neither owner nor administrator.
	 * @throws InvalidArgumentException When no such group exists.
	 *
	 * @return array The stored authorization block.
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	#[\Override]
	public function setOwnerGroup(Register $register, Schema $schema, ObjectEntity $object, ?string $group): array {
		$record = new OwnedRecord(register: $register, schema: $schema, object: $object);

		return $this->setOwnerGroupFor(record: $record, group: $group);
	}//end setOwnerGroup()

	/**
	 * Name the group that owns one record, or take the owning group away, and audit it.
	 *
	 * Owner or administrator, through the same resolver the read side uses, so
	 * "who may name the owning group" and "who is admitted unconditionally"
	 * cannot drift apart.
	 *
	 * @param OwnedRecord $record The record, its register and schema.
	 * @param string|null $group  The group id, or null to remove the owning group.
	 *
	 * @throws NotAuthorizedException When the caller is neither owner nor administrator.
	 * @throws InvalidArgumentException When no such group exists.
	 *
	 * @return array The stored authorization block.
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	#[\Override]
	public function setOwnerGroupFor(OwnedRecord $record, ?string $group): array {
		$object = $record->object;
		$this->caller->requireMayNameOwnerGroup(object: $object, group: $group);

		$before = $this->ownerGroups->current(object: $object);
		$block  = $this->ownerGroups->write(record: $record, group: $group);
		$this->log->grantAuditor?->recordOwnerGroup(object: $object, before: $before, after: $this->ownerGroups->current(object: $object));

		return $block;
	}//end setOwnerGroupFor()

	/**
	 * Move one record to a new owner, record it, announce it, and carry it down.
	 *
	 * The ONE place the owner changes. Every public method here funnels through
	 * it, so a transfer that is not recorded or not announced is not reachable.
	 *
	 * @param OwnedRecord $record The record, its register and schema, and its depth.
	 * @param OwnershipHandover $handover The new owner, the cascade flag and the records moved so far.
	 *
	 * @throws InvalidArgumentException When the record carries no uuid to key the write on.
	 *
	 * @return array{uuid: string, previousOwner: string|null, newOwner: string, changed: bool, children: array}
	 */
	private function transfer(OwnedRecord $record, OwnershipHandover $handover): array {
		$uuid = self::requireUuid(object: $record->object);

		$handover->visit(uuid: $uuid);

		$outcome = self::unchangedOutcome(record: $record, newOwner: $handover->newOwner);

		// Already theirs. Reported rather than written, so a repeated call is not
		// a second audit entry and not a second notification.
		if ($record->previousOwner === $handover->newOwner) {
			return $outcome;
		}

		$outcome['children'] = $this->handOver(record: $record, handover: $handover);
		$outcome['changed']  = true;
		$this->logHandover(outcome: $outcome);

		return $outcome;
	}//end transfer()

	/**
	 * The outcome of a transfer that has not (yet) changed anything.
	 *
	 * @param OwnedRecord $record   The record, with who held it; its uuid is known to be set.
	 * @param string      $newOwner Who is to hold it.
	 *
	 * @return array{uuid: string, previousOwner: string|null, newOwner: string, changed: bool, children: array}
	 */
	private static function unchangedOutcome(OwnedRecord $record, string $newOwner): array {
		return [
			'uuid' => (string)$record->object->getUuid(),
			'previousOwner' => $record->previousOwner,
			'newOwner' => $newOwner,
			'changed' => false,
			'children' => [],
		];
	}//end unchangedOutcome()

	/**
	 * Log a record that changed hands.
	 *
	 * @param array{uuid: string, previousOwner: string|null, newOwner: string, changed: bool, children: array} $outcome The transfer outcome.
	 *
	 * @return void
	 */
	private function logHandover(array $outcome): void {
		$this->log->logger->info(
			message: '[ObjectOwnershipService] A record changed hands',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'uuid' => $outcome['uuid'],
				'previousOwner' => $outcome['previousOwner'],
				'newOwner' => $outcome['newOwner'],
				'children' => count($outcome['children']),
			]
		);
	}//end logHandover()

	/**
	 * Write the new owner, record the change, tell the previous owner, and cascade.
	 *
	 * @param OwnedRecord $record The record changing hands; its uuid is known to be set.
	 * @param OwnershipHandover $handover The transfer run.
	 *
	 * @return array The per-child outcomes.
	 */
	private function handOver(OwnedRecord $record, OwnershipHandover $handover): array {
		$this->writeAndAuditOwner(record: $record, newOwner: $handover->newOwner);

		$this->notice->tell(record: $record, handover: $handover);

		if ($handover->cascade === true && $record->depth < OwnershipCascader::MAX_DEPTH) {
			return $this->cascader->carry(parent: $record, handover: $handover);
		}

		return [];
	}//end handOver()

	/**
	 * Write the new owner, end the previous owner's view, and record the change.
	 *
	 * @param OwnedRecord $record   The record changing hands; its uuid is known to be set.
	 * @param string      $newOwner Who holds it now.
	 *
	 * @return void
	 */
	private function writeAndAuditOwner(OwnedRecord $record, string $newOwner): void {
		$object = $record->object;

		// The state the audit entry compares against. A clone, because the entity
		// is mutated below and the trail would otherwise diff the row against
		// itself and record a handover that changed nothing.
		$before = clone $object;
		$this->writeOwnerOf(record: $record, owner: $newOwner);

		if ($record->previousOwner !== null && $record->previousOwner !== '') {
			$this->guards->sharerAccess?->endViewOf(object: $object, uid: $record->previousOwner);
		}

		$this->writers->auditTrailMapper->recordChange(
			change: new AuditedChange(old: $before, new: $object, action: self::AUDIT_ACTION)
		);
	}//end writeAndAuditOwner()

	/**
	 * Require that the caller may assign the record, and its family on a cascade.
	 *
	 * A trusted system operation and an administrator pass, unchanged. Anybody
	 * else needs a signed-in session and `assign` on the record ({@see OwnershipVerdicts::mayAssign()}).
	 *
	 * @param OwnedRecord $record  The record being assigned.
	 * @param bool        $cascade Whether the assignment carries to the record's children.
	 *
	 * @throws NotAuthorizedException When the caller may not assign the record or a child it would carry.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The cascade is a property of the request.
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md
	 */
	private function requireAssignRight(OwnedRecord $record, bool $cascade): void {
		if ((new SystemOperationContext())->isActive() === true
			|| $this->caller->isAdministrator() === true
		) {
			return;
		}

		$this->verdicts->requireAssignOnRecord(record: $record);
		if ($cascade === true) {
			$this->family->require(record: $record, action: 'assign');
		}
	}//end requireAssignRight()

}//end class
