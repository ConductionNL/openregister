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

use OCA\OpenRegister\Kernel\Contracts\AdministratorCheck;
use DateTime;
use InvalidArgumentException;
use OCA\OpenRegister\Db\AuditTrail\AuditedChange;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\PartialObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\SystemOperationContext;
use Throwable;

/**
 * Checked writes of an object's owner, recorded and announced.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) A checked write needs the
 * session, the groups, the users, the rules, the storage, the trail and the
 * notification; splitting it would scatter one decision over several classes.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) The complexity is the guard
 * clauses: four entry points, each refusing before it writes. Splitting them into
 * separate classes would put the refusals further from the write they protect,
 * which is the arrangement that produces a guard nothing calls.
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
	 * How many generations of children one transfer walks.
	 *
	 * A depth rather than an unbounded walk: a relation graph in live data is not
	 * reliably a tree, and a cycle in it must not turn a handover into a scan of
	 * the register. The visited set already stops a cycle from repeating a row;
	 * this stops a long chain from being followed for minutes.
	 *
	 * @var integer
	 */
	private const MAX_CASCADE_DEPTH = 5;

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
	}//end __construct()

	/**
	 * Take ownership of one record, as the acting user.
	 *
	 * THE NEW OWNER IS THE ACTING USER AND NOTHING ELSE. There is no parameter
	 * for it, which is the point: a method that accepted one would be a way to
	 * hand a record to somebody who never asked for it, and a way for a caller to
	 * put its own name on a record it may not edit.
	 *
	 * @param OwnedRecord $record  The record, its register and schema.
	 * @param bool        $cascade Whether the change carries to the record's children.
	 *
	 * @throws NotAuthorizedException When nobody is signed in, or the rules refuse this caller the edit.
	 *
	 * @return array The outcome, as {@see transfer()} describes it.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The cascade is a property of the
	 * request, not a second behaviour: one record or its family, same transfer.
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	#[\Override]
	public function claim(OwnedRecord $record, bool $cascade = false): array {
		$actor = $this->callerUid();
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
		if ($this->mayEdit(schema: $record->schema, object: $record->object) === false) {
			throw new NotAuthorizedException(
				message: 'Only somebody who may edit this record can take ownership of it'
			);
		}

		if ($cascade === true) {
			$this->requireRightOnFamily(record: $record, action: 'update');
		}
	}//end requireMayClaim()

	/**
	 * Require that the caller holds a verb on every child a cascade would carry.
	 *
	 * Walks the same family the cascade moves (records that reference the parent
	 * and share its owner, up to the depth cap) before anything is written, so a
	 * refused child fails the whole handover instead of leaving half a family moved.
	 *
	 * @param OwnedRecord $record The record being handed over.
	 * @param string      $action `update` for a claim, `assign` for an assignment.
	 *
	 * @throws NotAuthorizedException When the rules refuse the caller the verb on any child.
	 *
	 * @return void
	 */
	private function requireRightOnFamily(OwnedRecord $record, string $action): void {
		$rootUuid = $record->object->getUuid();
		$owner = $record->previousOwner;
		if ($this->isCascadable(uuid: $rootUuid, previousOwner: $owner) === false) {
			return;
		}

		foreach ($this->familyOf(record: $record) as $child) {
			$this->requireRightOnChild(child: $child, action: $action);
		}
	}//end requireRightOnFamily()

	/**
	 * The family a cascade would carry, breadth first, each member once, up to the depth cap.
	 *
	 * Lazy, so a refused member stops the walk before the next one is read.
	 *
	 * @param OwnedRecord $record The record being handed over; its uuid and owner are known to be set.
	 *
	 * @return \Generator<int, ObjectEntity> The members that share the record's owner.
	 */
	private function familyOf(OwnedRecord $record): \Generator {
		$rootUuid = (string)$record->object->getUuid();
		$seen     = [$rootUuid => true];
		$frontier = [[$rootUuid, $record->depth]];
		while ($frontier !== []) {
			$node = array_shift($frontier);
			foreach ($this->sameOwnerChildren(node: $node, owner: $record->previousOwner) as $child) {
				$childUuid = (string)$child->getUuid();
				if (self::firstVisit(seen: $seen, uuid: $childUuid) === true) {
					yield $child;
					$frontier[] = [$childUuid, ($node[1] + 1)];
				}
			}
		}
	}//end familyOf()

	/**
	 * Mark a uuid as seen, and tell whether this was the first time.
	 *
	 * @param array<string, true> $seen The uuids seen so far; the uuid is added.
	 * @param string              $uuid The uuid.
	 *
	 * @return bool True when the uuid had not been seen before.
	 */
	private static function firstVisit(array &$seen, string $uuid): bool {
		if (isset($seen[$uuid]) === true) {
			return false;
		}

		$seen[$uuid] = true;
		return true;
	}//end firstVisit()

	/**
	 * The whole children of one family member that carry a uuid and share the owner; none at the depth cap.
	 *
	 * @param array{0: string, 1: int} $node  The member's uuid and depth.
	 * @param string|null              $owner The owner the family shares.
	 *
	 * @return \Generator<int, ObjectEntity> The children.
	 */
	private function sameOwnerChildren(array $node, ?string $owner): \Generator {
		if ($node[1] >= self::MAX_CASCADE_DEPTH) {
			return;
		}

		foreach ($this->childCandidates(uuid: $node[0]) as $candidate) {
			$child = $this->wholeChild(child: $candidate);
			if (self::isOwnedChild(child: $child, owner: $owner) === true) {
				yield $child;
			}
		}
	}//end sameOwnerChildren()

	/**
	 * Whether a child was read, carries a uuid and has the given owner.
	 *
	 * @param ObjectEntity|null $child The child, or null when it could not be read.
	 * @param string|null       $owner The owner.
	 *
	 * @return bool
	 *
	 * @phpstan-assert-if-true ObjectEntity $child
	 */
	private static function isOwnedChild(?ObjectEntity $child, ?string $owner): bool {
		return $child !== null && $child->getUuid() !== null && $child->getOwner() === $owner;
	}//end isOwnedChild()

	/**
	 * Require that the caller holds a verb on one child of a cascade.
	 *
	 * @param ObjectEntity $child  The child.
	 * @param string       $action `update` for a claim, `assign` for an assignment.
	 *
	 * @throws NotAuthorizedException When the child's schema cannot be read or the rules refuse the verb.
	 *
	 * @return void
	 */
	private function requireRightOnChild(ObjectEntity $child, string $action): void {
		if ($this->holdsRightOnChild(child: $child, action: $action) === true) {
			return;
		}

		if ($action === 'assign') {
			throw new NotAuthorizedException(
				message: 'Only somebody who may assign every related record can assign this record with its related records'
			);
		}

		throw new NotAuthorizedException(
			message: 'Only somebody who may edit every related record can take ownership of this record with its related records'
		);
	}//end requireRightOnChild()

	/**
	 * Whether the caller holds the verb on a child: `assign` for an assignment, edit otherwise; never when its schema cannot be read.
	 *
	 * @param ObjectEntity $child  The child.
	 * @param string       $action `update` for a claim, `assign` for an assignment.
	 *
	 * @return bool
	 */
	private function holdsRightOnChild(ObjectEntity $child, string $action): bool {
		$schema = $this->childSchema(child: $child);
		if ($schema === null) {
			return false;
		}

		if ($action === 'assign') {
			return $this->mayAssign(schema: $schema, object: $child);
		}

		return $this->mayEdit(schema: $schema, object: $child);
	}//end holdsRightOnChild()

	/**
	 * The child's schema, or null when it cannot be read.
	 *
	 * @param ObjectEntity $child The child.
	 *
	 * @return Schema|null The schema.
	 */
	private function childSchema(ObjectEntity $child): ?Schema {
		try {
			return $this->sources->lookup->schemaMapper->find((int)$child->getSchema());
		} catch (Throwable $e) {
			return null;
		}
	}//end childSchema()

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
		$this->requireExistingUser(uid: $handover->newOwner);

		return $this->transfer(record: $record, handover: $handover);
	}//end assign()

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
		if (SystemOperationContext::isActive() === false) {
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
		$this->requireAdmin();
		$this->requireExistingUser(uid: $reassignment->newOwner);

		if ($identifiers === []) {
			throw new InvalidArgumentException('Name at least one record to reassign');
		}

		return $this->reassignAll(identifiers: $identifiers, reassignment: $reassignment);
	}//end reassign()

	/**
	 * Reassign every named record, one outcome per record, and log the totals.
	 *
	 * @param array                 $identifiers  The records, by uuid, id, slug or uri.
	 * @param OwnershipReassignment $reassignment The new owner and the cascade flag.
	 *
	 * @return array{newOwner: string, transferred: array, failed: array, unchanged: array}
	 */
	private function reassignAll(array $identifiers, OwnershipReassignment $reassignment): array {
		$newOwner = $reassignment->newOwner;
		$buckets = ['transferred' => [], 'unchanged' => [], 'failed' => []];

		foreach ($identifiers as $identifier) {
			$result = $this->reassignOne(identifier: $identifier, reassignment: $reassignment);
			$buckets[$result['bucket']][] = $result['entry'];
		}

		$this->logBulkReassignment(newOwner: $newOwner, buckets: $buckets);

		return [
			'newOwner' => $newOwner,
			'transferred' => $buckets['transferred'],
			'unchanged' => $buckets['unchanged'],
			'failed' => $buckets['failed'],
		];
	}//end reassignAll()

	/**
	 * Log the totals of a bulk reassignment.
	 *
	 * @param string                                                     $newOwner The new owner.
	 * @param array{transferred: array, unchanged: array, failed: array} $buckets  The per-record outcomes.
	 *
	 * @return void
	 */
	private function logBulkReassignment(string $newOwner, array $buckets): void {
		$this->log->logger->info(
			message: '[ObjectOwnershipService] Reassigned records in bulk',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'newOwner' => $newOwner,
				'transferred' => count($buckets['transferred']),
				'unchanged' => count($buckets['unchanged']),
				'failed' => count($buckets['failed']),
			]
		);
	}//end logBulkReassignment()

	/**
	 * Reassign one record of a bulk run, never throwing.
	 *
	 * @param mixed                 $identifier   The record's identifier, as the caller passed it.
	 * @param OwnershipReassignment $reassignment The new owner and the cascade flag.
	 *
	 * @return array{bucket: string, entry: mixed} Which result list the record lands in, and its entry.
	 */
	private function reassignOne(mixed $identifier, OwnershipReassignment $reassignment): array {
		if (is_string($identifier) === false || $identifier === '') {
			return [
				'bucket' => 'failed',
				'entry' => ['identifier' => '', 'reason' => 'An empty identifier cannot be resolved'],
			];
		}

		try {
			return $this->reassignFound(identifier: $identifier, reassignment: $reassignment);
		} catch (Throwable $e) {
			return ['bucket' => 'failed', 'entry' => ['identifier' => $identifier, 'reason' => $e->getMessage()]];
		}
	}//end reassignOne()

	/**
	 * Resolve one record by identifier and transfer it.
	 *
	 * @param string                $identifier   The record's identifier.
	 * @param OwnershipReassignment $reassignment The new owner and the cascade flag.
	 *
	 * @return array{bucket: string, entry: mixed} Which result list the record lands in, and its entry.
	 *
	 * @throws Throwable When the record cannot be found or transferred.
	 */
	private function reassignFound(string $identifier, OwnershipReassignment $reassignment): array {
		$record = $this->ownedRecordFound(identifier: $identifier);
		if ($record === null) {
			return [
				'bucket' => 'failed',
				'entry' => ['identifier' => $identifier, 'reason' => 'The record has no register or schema'],
			];
		}

		$outcome = $this->transfer(record: $record, handover: $reassignment->handover());

		if ($outcome['changed'] === false) {
			return ['bucket' => 'unchanged', 'entry' => $identifier];
		}

		return ['bucket' => 'transferred', 'entry' => $outcome];
	}//end reassignFound()

	/**
	 * The record an identifier names, across all sources, or null when it has no register or schema.
	 *
	 * @param string $identifier The record's identifier.
	 *
	 * @return OwnedRecord|null The record with its register and schema.
	 *
	 * @throws \Throwable When the lookup fails.
	 */
	private function ownedRecordFound(string $identifier): ?OwnedRecord {
		$context  = $this->sources->lookup->magicMapper->findAcrossAllSources(identifier: $identifier);
		$register = $context['register'];
		$schema   = $context['schema'];
		if (($register instanceof Register) === false || ($schema instanceof Schema) === false) {
			return null;
		}

		return new OwnedRecord(register: $register, schema: $schema, object: $context['object']);
	}//end ownedRecordFound()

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
		$this->requireMayNameOwnerGroup(object: $object, group: $group);

		$this->requireKnownGroup(group: $group);

		// Read-modify-write ONE key, exactly as the scope is written: an action
		// override or a scope in the same block must survive this.
		$block = ($object->getAuthorization() ?? []);
		$before = $this->groupNameOf(value: ($block[ObjectScopeResolver::OWNER_GROUP_KEY] ?? null));

		$block = $this->withOwnerGroup(block: $block, group: $group);
		$this->writeAuthorization(record: $record, block: $block);

		$this->log->grantAuditor?->recordOwnerGroup(
			object: $object,
			before: $before,
			after: $this->groupNameOf(value: ($block[ObjectScopeResolver::OWNER_GROUP_KEY] ?? null))
		);

		return $block;
	}//end setOwnerGroupFor()

	/**
	 * Write a record's authorization block to its table and onto the loaded object.
	 *
	 * @param OwnedRecord          $record The record.
	 * @param array<string, mixed> $block  The whole authorization block.
	 *
	 * @return void
	 */
	private function writeAuthorization(OwnedRecord $record, array $block): void {
		$this->writers->authorizationWriter->writeAuthorizationBlock(
			table: new RegisterSchema(register: $record->register, schema: $record->schema),
			assignment: new AuthorizationAssignment(objectUuid: (string)$record->object->getUuid(), block: $block)
		);

		$record->object->setAuthorization($block);
	}//end writeAuthorization()

	/**
	 * Refuse an owning group that does not exist; null or '' clears and passes.
	 *
	 * @param string|null $group The group, or null/'' to clear.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When a named group does not exist.
	 */
	private function requireKnownGroup(?string $group): void {
		if ($this->namesAGroup(group: $group) === true && $this->sources->directory->groupManager->groupExists($group) === false) {
			throw new InvalidArgumentException('No such group: ' . $group);
		}
	}//end requireKnownGroup()

	/**
	 * Whether an owning-group argument names a group (rather than clearing it).
	 *
	 * @param string|null $group The argument.
	 *
	 * @return bool True for a non-empty string.
	 */
	private function namesAGroup(?string $group): bool {
		return ($group !== null && $group !== '');
	}//end namesAGroup()

	/**
	 * The authorization block with the owning group set, or removed for null/''.
	 *
	 * @param array<string, mixed> $block The block.
	 * @param string|null $group The group, or null/'' to clear.
	 *
	 * @return array<string, mixed> The block.
	 */
	private function withOwnerGroup(array $block, ?string $group): array {
		if ($this->namesAGroup(group: $group) === false) {
			unset($block[ObjectScopeResolver::OWNER_GROUP_KEY]);
			return $block;
		}

		$block[ObjectScopeResolver::OWNER_GROUP_KEY] = $group;
		return $block;
	}//end withOwnerGroup()

	/**
	 * The group name an authorization block holds, or null for none.
	 *
	 * @param mixed $value The stored `ownerGroup` value.
	 *
	 * @return string|null The group id.
	 */
	private function groupNameOf(mixed $value): ?string {
		if (is_string($value) === true && trim($value) !== '') {
			return trim($value);
		}

		return null;
	}//end groupNameOf()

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

		$this->notifyPreviousOwner(record: $record, newOwner: $handover->newOwner);

		if ($handover->cascade === true && $record->depth < self::MAX_CASCADE_DEPTH) {
			return $this->cascadeToChildren(parent: $record, handover: $handover);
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
	 * Carry one transfer down to the record's children.
	 *
	 * A CHILD HERE IS A RECORD THAT REFERENCES THIS ONE AND SHARES ITS OWNER.
	 * Both halves are needed. The reference is what makes it a child rather than
	 * an unrelated record; the shared owner is what makes moving it right — a
	 * child somebody else owns is their record, and a handover must not quietly
	 * take it from them.
	 *
	 * Fail-soft per child, and that is deliberate: the parent has already changed
	 * hands and is recorded. A child that cannot be moved is logged and the walk
	 * continues, because the alternative is a half-done cascade that reports a
	 * failure for the whole handover that did in fact happen.
	 *
	 * @param OwnedRecord $parent The record that just changed hands, with its previous owner.
	 * @param OwnershipHandover $handover The transfer run.
	 *
	 * @return array The per-child outcomes.
	 */
	private function cascadeToChildren(OwnedRecord $parent, OwnershipHandover $handover): array {
		$uuid = $parent->object->getUuid();
		$previousOwner = $parent->previousOwner;
		if ($this->isCascadable(uuid: $uuid, previousOwner: $previousOwner) === false) {
			return [];
		}

		return $this->carryToCandidates(
			uuid: $uuid,
			cascade: new OwnershipCascade(parent: $parent, handover: $handover)
		);
	}//end cascadeToChildren()

	/**
	 * Carry a cascade to every child candidate of a record, keeping the outcomes of the transfers that happened.
	 *
	 * @param string           $uuid    The parent record's uuid.
	 * @param OwnershipCascade $cascade The cascade to carry.
	 *
	 * @return array<int, array<string, mixed>> The outcome per child that was carried.
	 */
	private function carryToCandidates(string $uuid, OwnershipCascade $cascade): array {
		$outcomes = [];
		foreach ($this->childCandidates(uuid: $uuid) as $candidate) {
			$outcome = $this->carryToCandidate(candidate: $candidate, cascade: $cascade);
			if ($outcome !== null) {
				$outcomes[] = $outcome;
			}
		}

		return $outcomes;
	}//end carryToCandidates()

	/**
	 * Carry a handover to one candidate child; null when it is not carried or that failed (logged).
	 *
	 * @param ObjectEntity     $candidate The candidate from the relation lookup.
	 * @param OwnershipCascade $cascade   The parent and the transfer run.
	 *
	 * @return array|null The child's outcome.
	 */
	private function carryToCandidate(ObjectEntity $candidate, OwnershipCascade $cascade): ?array {
		$child = $this->wholeChild(child: $candidate);
		if ($child === null || $cascade->handover->carries(child: $child, previousOwner: $cascade->parent->previousOwner) === false) {
			return null;
		}

		return $this->carryToChild(child: $child, cascade: $cascade);
	}//end carryToCandidate()

	/**
	 * Whether a parent can seed a cascade: it has a uuid and had an owner.
	 *
	 * @param string|null $uuid The parent's uuid.
	 * @param string|null $previousOwner The parent's owner before the handover.
	 *
	 * @return bool True when its children may be looked up.
	 */
	private function isCascadable(?string $uuid, ?string $previousOwner): bool {
		return ($uuid !== null && $previousOwner !== null && $previousOwner !== '');
	}//end isCascadable()

	/**
	 * The records that relate to a parent, or none when they cannot be read.
	 *
	 * @param string $uuid The parent's uuid.
	 *
	 * @return ObjectEntity[] The candidates.
	 */
	private function childCandidates(string $uuid): array {
		try {
			return $this->sources->lookup->magicMapper->findByRelationUsingRelationsColumn($uuid);
		} catch (Throwable $e) {
			$this->log->logger->warning(
				message: '[ObjectOwnershipService] Could not read the children of a record',
				context: ['file' => __FILE__, 'line' => __LINE__, 'uuid' => $uuid, 'error' => $e->getMessage()]
			);
			return [];
		}
	}//end childCandidates()

	/**
	 * The child as stored, read again when the relation lookup returned only some of its columns.
	 *
	 * The relation lookup answers partial rows without an owner, so the shared-owner
	 * test would never hold for them. The read applies the caller's access rules: a
	 * child the caller may not read is skipped.
	 *
	 * @param ObjectEntity $child The candidate from the relation lookup.
	 *
	 * @return ObjectEntity|null The whole child, or null when it cannot be read (logged).
	 */
	private function wholeChild(ObjectEntity $child): ?ObjectEntity {
		if (($child instanceof PartialObjectEntity) === false) {
			return $child;
		}

		try {
			$found = $this->sources->lookup->magicMapper->findAcrossAllSources(identifier: (string)$child->getUuid());
		} catch (Throwable $e) {
			$this->log->logger->warning(
				message: '[ObjectOwnershipService] Could not read a child record',
				context: ['file' => __FILE__, 'line' => __LINE__, 'uuid' => $child->getUuid(), 'exception' => get_class($e)]
			);
			return null;
		}

		return self::wholeObjectOf(found: $found);
	}//end wholeChild()

	/**
	 * The whole object a cross-source lookup found, or null when it found none or only a partial row.
	 *
	 * @param array<string, mixed> $found The lookup's answer.
	 *
	 * @return ObjectEntity|null
	 */
	private static function wholeObjectOf(array $found): ?ObjectEntity {
		$object = ($found['object'] ?? null);
		if (($object instanceof ObjectEntity) === false || ($object instanceof PartialObjectEntity) === true) {
			return null;
		}

		return $object;
	}//end wholeObjectOf()

	/**
	 * Carry a handover to one child, or null when that failed (logged).
	 *
	 * @param ObjectEntity     $child   The child.
	 * @param OwnershipCascade $cascade The parent being handed over, and the run.
	 *
	 * @return array<string, mixed>|null The child's outcome, or null.
	 */
	private function carryToChild(ObjectEntity $child, OwnershipCascade $cascade): ?array {
		try {
			return $this->transfer(
				record: $this->childRecord(child: $child, depth: $cascade->childDepth()),
				handover: $cascade->handover
			);
		} catch (Throwable $e) {
			$this->warn(
				message: '[ObjectOwnershipService] Could not carry a handover to a child record',
				context: ['uuid' => $child->getUuid(), 'error' => $e->getMessage()]
			);
			return null;
		}//end try
	}//end carryToChild()

	/**
	 * Log a warning with this file and line in its context.
	 *
	 * @param string               $message The message.
	 * @param array<string, mixed> $context What else to log.
	 *
	 * @return void
	 */
	private function warn(string $message, array $context): void {
		$this->log->logger->warning(
			message: $message,
			context: array_merge(['file' => __FILE__, 'line' => __LINE__], $context)
		);
	}//end warn()

	/**
	 * A child record with its own register and schema resolved.
	 *
	 * @param ObjectEntity $child The child record.
	 * @param int $depth Its generation below the transferred record.
	 *
	 * @return OwnedRecord The child, ready to change hands.
	 *
	 * @throws Throwable When its register or schema cannot be found.
	 */
	private function childRecord(ObjectEntity $child, int $depth): OwnedRecord {
		$childRegister = $this->sources->lookup->registerMapper->find((int)$child->getRegister());
		$childSchema = $this->sources->lookup->schemaMapper->find((int)$child->getSchema());

		return new OwnedRecord(register: $childRegister, schema: $childSchema, object: $child, depth: $depth);
	}//end childRecord()

	/**
	 * Tell the previous owner that their record changed hands.
	 *
	 * Fail-soft. A notification that could not be delivered must not undo a
	 * transfer that is already written and recorded; the audit entry is the
	 * durable record, the notification is the courtesy.
	 *
	 * Nobody is told when there was no previous owner, when the record was held
	 * by the system, or when the previous owner is the one who took it.
	 *
	 * @param OwnedRecord $record The record, with who held it.
	 * @param string $newOwner Who holds it now.
	 *
	 * @return void
	 */
	private function notifyPreviousOwner(OwnedRecord $record, string $newOwner): void {
		if ($this->shouldNotify(previousOwner: $record->previousOwner, newOwner: $newOwner) === false) {
			return;
		}

		try {
			$this->sendHandoverNotification(record: $record, newOwner: $newOwner);
		} catch (Throwable $e) {
			$this->logNotificationFailure(object: $record->object, error: $e);
		}
	}//end notifyPreviousOwner()

	/**
	 * Log a handover notification that could not be sent; the handover itself stands.
	 *
	 * @param ObjectEntity $object The record that changed hands.
	 * @param Throwable    $error  Why the notification failed.
	 *
	 * @return void
	 */
	private function logNotificationFailure(ObjectEntity $object, Throwable $error): void {
		$this->log->logger->warning(
			message: '[ObjectOwnershipService] Could not tell the previous owner about a handover',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'uuid' => $object->getUuid(),
				'error' => $error->getMessage(),
			]
		);
	}//end logNotificationFailure()

	/**
	 * Send the previous owner the handover notification.
	 *
	 * @param OwnedRecord $record   The record, with who held it; the previous owner is known to be set.
	 * @param string      $newOwner Who holds it now.
	 *
	 * @return void
	 */
	private function sendHandoverNotification(OwnedRecord $record, string $newOwner): void {
		$object = $record->object;
		$notification = $this->writers->notificationManager->createNotification();
		$notification->setApp('openregister');
		$notification->setUser((string)$record->previousOwner);
		$notification->setDateTime(new DateTime());
		$notification->setObject('object', (string)$object->getUuid());
		$notification->setSubject(self::NOTIFICATION_SUBJECT, $this->handoverSubject(record: $record, newOwner: $newOwner));
		$this->writers->notificationManager->notify($notification);
	}//end sendHandoverNotification()

	/**
	 * The parameters of the handover notification's subject.
	 *
	 * @param OwnedRecord $record   The record, with who held it.
	 * @param string      $newOwner Who holds it now.
	 *
	 * @return array<string, string|null>
	 */
	private function handoverSubject(OwnedRecord $record, string $newOwner): array {
		$object = $record->object;
		return [
			'objectTitle' => ($object->getName() ?? (string)$object->getUuid()),
			'objectUuid' => (string)$object->getUuid(),
			'previousOwner' => $record->previousOwner,
			'newOwner' => $newOwner,
			'actor' => ($this->callerUid() ?? $newOwner),
		];
	}//end handoverSubject()

	/**
	 * Whether a previous owner exists, differs from the new one, and is still a user.
	 *
	 * @param string|null $previousOwner The previous owner.
	 * @param string $newOwner The new owner.
	 *
	 * @return bool True when the previous owner should be told.
	 */
	private function shouldNotify(?string $previousOwner, string $newOwner): bool {
		if ($previousOwner === null || $previousOwner === '' || $previousOwner === $newOwner) {
			return false;
		}

		return $this->sources->directory->userManager->userExists($previousOwner);
	}//end shouldNotify()

	/**
	 * Whether the rules admit this caller to edit this record.
	 *
	 * Asked of {@see PermissionHandlerInterface} rather than answered here, so a takeover
	 * is governed by the same verdict an ordinary edit is — including the private
	 * scope, the owning group and any deny rule.
	 *
	 * @param Schema $schema The record's schema.
	 * @param ObjectEntity $object The record.
	 *
	 * @return bool True when the caller may edit it.
	 */
	private function mayEdit(Schema $schema, ObjectEntity $object): bool {
		try {
			return $this->guards->permissions->hasPermission(
				ask: (new PermissionAsk(schema: $schema, action: 'update'))
					->askedBy(userId: null, objectOwner: $object->getOwner())
					->about(object: $object, register: null)
			);
		} catch (Throwable $e) {
			// Fail closed: a verdict that could not be reached is not a yes.
			$this->log->logger->warning(
				message: '[ObjectOwnershipService] Could not decide whether the caller may edit; refusing',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()]
			);
			return false;
		}
	}//end mayEdit()

	/**
	 * Require that the caller may name the group that owns the record.
	 *
	 * The owner, the owning group and an administrator, as before. Beside them a
	 * holder of the organisation's `grant_manage` special right on this record
	 * ({@see GrantManageGuard}). The owning group reads and changes the
	 * record, so a holder admitted by the special right alone may not name a
	 * group it is in: the right decides who else is let in, never the holder.
	 *
	 * @param ObjectEntity $object The record.
	 * @param string|null $group The group being named, or null to take it away.
	 *
	 * @throws NotAuthorizedException When the caller may not.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	private function requireMayNameOwnerGroup(ObjectEntity $object, ?string $group): void {
		$caller     = new GrantCaller(userId: $this->callerUid(), userGroups: $this->callerGroups());
		$admittedAs = $this->admittedToManage(caller: $caller, object: $object);
		if ($this->guards->grantManage->letsItselfIn(
			admittedAs: $admittedAs,
			caller: $caller,
			principal: new GrantedPrincipal(group: $group)
		) === true
		) {
			throw new NotAuthorizedException(
				message: 'The right to manage grants does not let its holder name its own group as the owner'
			);
		}
	}//end requireMayNameOwnerGroup()

	/**
	 * How the caller is admitted to manage the record's grants; refused when not at all.
	 *
	 * @param GrantCaller  $caller The caller.
	 * @param ObjectEntity $object The record.
	 *
	 * @return string How the caller is admitted.
	 *
	 * @throws NotAuthorizedException When the caller is neither the owner nor an administrator.
	 */
	private function admittedToManage(GrantCaller $caller, ObjectEntity $object): string {
		$admittedAs = $this->guards->grantManage->admittedAs(caller: $caller, object: $object);
		if ($admittedAs === null) {
			throw new NotAuthorizedException(
				message: 'Only the owner or an administrator may change who owns this record'
			);
		}

		return $admittedAs;
	}//end admittedToManage()

	/**
	 * Require that the caller administers the instance, or that a trusted system operation runs.
	 *
	 * @throws NotAuthorizedException When they do not.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SystemOperationContext::isActive is the static scope check every system guard reads.
	 */
	private function requireAdmin(): void {
		// A trusted system operation (an install, a repair, an example set's
		// seeding) has no session user and acts for the application itself.
		if (SystemOperationContext::isActive() === true) {
			return;
		}

		if ($this->callerIsAdministrator() === false) {
			throw new NotAuthorizedException(
				message: 'Only an administrator may assign a record to somebody else'
			);
		}
	}//end requireAdmin()

	/**
	 * Require that the caller may assign the record, and its family on a cascade.
	 *
	 * A trusted system operation and an administrator pass, unchanged. Anybody
	 * else needs a signed-in session and `assign` on the record ({@see mayAssign()}).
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
		if (SystemOperationContext::isActive() === true
			|| $this->callerIsAdministrator() === true
		) {
			return;
		}

		$this->requireAssignOnRecord(record: $record);
		if ($cascade === true) {
			$this->requireRightOnFamily(record: $record, action: 'assign');
		}
	}//end requireAssignRight()

	/**
	 * Require that a caller who is neither the system nor an administrator holds `assign` on the record itself.
	 *
	 * @param OwnedRecord $record The record being assigned.
	 *
	 * @throws NotAuthorizedException When nobody declared `assign` there, or the rules refuse it to the caller.
	 *
	 * @return void
	 */
	private function requireAssignOnRecord(OwnedRecord $record): void {
		// Where nobody declared `assign`, the refusal is the one callers have
		// always had: the right is still an administrator's.
		if ($this->callerUid() === null || $this->assignDeclared(schema: $record->schema, object: $record->object) === false) {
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
	private function mayAssign(Schema $schema, ObjectEntity $object): bool {
		if ($this->assignDeclared(schema: $schema, object: $object) === false) {
			return false;
		}

		return $this->assignPermitted(schema: $schema, object: $object);
	}//end mayAssign()

	/**
	 * Whether the rules grant the caller `assign` on the record; false when no verdict could be reached.
	 *
	 * @param Schema       $schema The record's schema.
	 * @param ObjectEntity $object The record.
	 *
	 * @return bool
	 */
	private function assignPermitted(Schema $schema, ObjectEntity $object): bool {
		try {
			return $this->guards->permissions->hasPermission(
				ask: (new PermissionAsk(schema: $schema, action: 'assign'))
					->askedBy(userId: null, objectOwner: $object->getOwner())
					->about(object: $object, register: null)
			);
		} catch (Throwable $e) {
			// Fail closed: a verdict that could not be reached is not a yes.
			$this->warn(
				message: '[ObjectOwnershipService] Could not decide whether the caller may assign; refusing',
				context: ['error' => $e->getMessage()]
			);
			return false;
		}
	}//end assignPermitted()

	/**
	 * Whether the record's cascaded authorization block declares `assign`.
	 *
	 * @param Schema       $schema The record's schema.
	 * @param ObjectEntity $object The record.
	 *
	 * @return bool True when `assign` names at least one rule; false when absent, empty, malformed or unreadable.
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md
	 */
	private function assignDeclared(Schema $schema, ObjectEntity $object): bool {
		try {
			$authorization = $this->guards->permissions->resolveAuthorization(schema: $schema, object: $object);
		} catch (Throwable $e) {
			$this->log->logger->warning(
				message: '[ObjectOwnershipService] Could not read the authorization block; assign stays with administrators',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()]
			);
			return false;
		}

		$declared = ($authorization['assign'] ?? null);

		return is_array($declared) === true && $declared !== [];
	}//end assignDeclared()

	/**
	 * Require that a named new owner is a real user.
	 *
	 * A uid nobody answers to is worse than no owner at all: the record looks
	 * accounted for and reaches nobody.
	 *
	 * @param string $uid The named new owner.
	 *
	 * @throws InvalidArgumentException When no such user exists.
	 *
	 * @return void
	 */
	private function requireExistingUser(string $uid): void {
		if ($uid === '' || $this->sources->directory->userManager->userExists($uid) === false) {
			throw new InvalidArgumentException('No such user: ' . $uid);
		}
	}//end requireExistingUser()

	/**
	 * The caller's uid.
	 *
	 * @return string|null The uid, or null when anonymous.
	 */
	private function callerUid(): ?string {
		return $this->guards->userSession->getUser()?->getUID();
	}//end callerUid()

	/**
	 * Whether the session caller is an administrator, by Nextcloud's own check.
	 *
	 * Through `IGroupManager::isAdmin()`, so an `admin` group member outside
	 * `allowed_admin_ranges` is not one.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/platform-provided-capabilities/spec.md#REQ-PPC-005
	 */
	private function callerIsAdministrator(): bool {
		return AdministratorCheck::isAdministrator(
			groupManager: $this->sources->directory->groupManager,
			user: $this->guards->userSession->getUser()
		);
	}//end callerIsAdministrator()

	/**
	 * The caller's group ids.
	 *
	 * @return string[] The groups, empty when anonymous.
	 */
	private function callerGroups(): array {
		$user = $this->guards->userSession->getUser();
		if ($user === null) {
			return [];
		}

		return $this->sources->directory->groupManager->getUserGroupIds($user);
	}//end callerGroups()

}//end class
