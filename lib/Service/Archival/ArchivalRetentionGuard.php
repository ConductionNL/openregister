<?php

/**
 * OpenRegister ArchivalRetentionGuard
 *
 * The consumer side of the archival-immutability rule for the paths that do
 * NOT delete through a controller: the GDPR/AVG erasure services and the
 * referential-integrity cascade.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Archival
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Archival;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\CascadeRetentionCheckInterface;

/**
 * Decide whether a record is retained, and say so in words a handler can use.
 *
 * RETENTION WINS OVER ERASURE. A record on a schema declaring
 * `x-openregister-archival` is held under a legal obligation, and an erasure
 * request does not lift that obligation: GDPR art. 17(3)(b) exempts processing
 * required by law, and for a Dutch government record the Archiefwet is that law.
 * So the erasure paths REFUSE the row, RECORD the refusal, and REPORT it back
 * with the rest of the request's answer.
 *
 * The refusal is per row. A request over a mixed set still erases everything
 * that is not retained: one held record must never block a lawful erasure of
 * the others.
 *
 * FOUR DELETE DOORS ALREADY ASK THIS QUESTION — `objects#destroy`,
 * `deletedDestruction#destroy`, `bulk#delete` and `bulk#deleteSchema` via
 * {@see \OCA\OpenRegister\Service\SchemaDeletionService}. They ask it of
 * {@see Schema::hasArchivalAnnotation()}, the single definition of "is
 * archival". This guard is the fifth consumer of that same method, not a fifth
 * definition of the rule: it does not re-read the annotation, and it does not
 * restate the condition. Change the rule in one place and every door moves.
 *
 * A LEGAL HOLD IS THE SECOND THING THIS GUARD ANSWERS, and the only one that
 * is a property of the record rather than of its schema. It is read from
 * {@see \OCA\OpenRegister\Db\ObjectEntity::hasActiveLegalHold()}, the single
 * definition of "held", so the guard has no opinion of its own here either.
 * {@see self::cascadeRefusal()} is handed a uuid rather than a record, so the
 * cascade walk, which does hold the record, passes the hold's answer along
 * (openregister#3975 finding 2): a held record reached through a parent's delete
 * is kept, exactly as it is when an erasure reaches it directly.
 *
 * FAILS CLOSED. A record whose schema cannot be resolved is refused, because an
 * unresolvable schema is precisely the case where the annotation cannot be read
 * and the record might be retained. That refusal is reported under its own
 * ground so a handler can tell "the law holds this" from "we could not tell".
 *
 * @spec openspec/specs/archival-annotation-vocabulary/spec.md
 */
class ArchivalRetentionGuard implements CascadeRetentionCheckInterface {

	/**
	 * Ground: the record is retained under a legal archival obligation.
	 *
	 * @var string
	 */
	public const GROUND_ARCHIVAL = 'ARCHIVAL_RETENTION_OBLIGATION';

	/**
	 * Ground: an active legal hold keeps this record, whatever its schema says.
	 *
	 * @var string
	 */
	public const GROUND_LEGAL_HOLD = 'ACTIVE_LEGAL_HOLD';

	/**
	 * Ground: the record's schema could not be resolved, so it was left alone.
	 *
	 * @var string
	 */
	public const GROUND_UNRESOLVED = 'SCHEMA_UNRESOLVED';

	/**
	 * Context: an erasure request reached this record.
	 *
	 * @var string
	 */
	public const CONTEXT_ERASURE = 'erasure';

	/**
	 * Context: a parent's delete cascaded onto this record.
	 *
	 * @var string
	 */
	public const CONTEXT_CASCADE = 'cascade';

	/**
	 * What each refusal says, per context and ground.
	 *
	 * This text reaches a citizen exercising a legal right, so it names the
	 * obligation rather than the mechanism, and it ends on what happens next.
	 *
	 * @var array<string, array<string, array<string, string>>>
	 */
	private const WORDING = [
		self::CONTEXT_ERASURE => [
			self::GROUND_ARCHIVAL => [
				'message' => 'The law requires us to keep this record, so we did not erase it.',
				'basis' => 'GDPR art. 17(3)(b) and the Archiefwet.',
				'action' => 'Name this record in your answer to the requester. '
					. 'A records officer decides when it may be destroyed.',
			],
			self::GROUND_LEGAL_HOLD => [
				'message' => 'This record is under a legal hold, so we did not erase it.',
				'basis' => 'A hold placed by a records officer, usually for a case or an investigation.',
				'action' => 'Name this record in your answer to the requester. '
					. 'It can be erased once the hold is released.',
			],
			self::GROUND_UNRESOLVED => [
				'message' => 'We could not read the retention rules for this record, so we left it alone.',
				'basis' => 'Precaution, because a retention rule we cannot read may be a legal one.',
				'action' => 'Ask an administrator to repair the schema, then run the request again.',
			],
		],
		self::CONTEXT_CASCADE => [
			self::GROUND_ARCHIVAL => [
				'message' => 'The law requires us to keep this record. Its parent is gone, this record stays.',
				'basis' => 'GDPR art. 17(3)(b) and the Archiefwet.',
				'action' => 'Point this record at a live parent, or record why the reference may dangle.',
			],
			self::GROUND_LEGAL_HOLD => [
				'message' => 'This record is under a legal hold. Its parent is gone, this record stays.',
				'basis' => 'A hold placed by a records officer, usually for a case or an investigation.',
				'action' => 'Point this record at a live parent, or clean it up once the hold is released.',
			],
			self::GROUND_UNRESOLVED => [
				'message' => 'We could not read the retention rules for this record, so we left it alone.',
				'basis' => 'Precaution, because a retention rule we cannot read may be a legal one.',
				'action' => 'Ask an administrator to repair the schema, then clean up this record by hand.',
			],
		],
	];

	/**
	 * Memoised schema lookups, keyed by the raw schema identifier.
	 *
	 * Holds `false` for an identifier that could not be resolved, so a repeated
	 * miss inside one request does not re-hit the mapper.
	 *
	 * @var array<string, Schema|false>
	 */
	private array $schemaMemo = [];

	/**
	 * Constructor.
	 *
	 * @param ArchivalSchemaLookup $lookup Schema reader, used unscoped (see resolveSchema()), and logger.
	 */
	public function __construct(
		private readonly ArchivalSchemaLookup $lookup,
	) {
	}//end __construct()

	/**
	 * Decide whether an erasure request may destroy this record.
	 *
	 * Two things can hold it: an active legal hold on the record itself, and
	 * the archival obligation its schema declares. Each is reported under its
	 * own ground, because a hold a records officer can release is not the same
	 * answer as a statutory retention period nobody can.
	 *
	 * @param ObjectEntity $object The record an erasure request has reached.
	 *
	 * @return array<string, mixed>|null The withheld report, or null when the erasure may proceed.
	 *
	 * @spec openspec/specs/archival-annotation-vocabulary/spec.md
	 */
	public function erasureRefusal(ObjectEntity $object): ?array {
		// A LEGAL HOLD IS ASKED FIRST, and it is asked of the record rather
		// than of the schema. The archival annotation below says what the law
		// requires of every record on a schema; a hold says what a records
		// officer requires of THIS record, and it applies on an ordinary
		// schema that declares no annotation at all. Asking the schema
		// question first would let every held record on an ordinary schema
		// through, which is exactly the gap this guard closed for the AVG
		// pass.
		$candidate = new DeletionCandidate(
			uuid: (string)($object->getUuid() ?? ''),
			schema: $object->getSchema(),
			register: $object->getRegister(),
			operation: self::CONTEXT_ERASURE
		);
		if ($object->hasActiveLegalHold() === true) {
			return $this->report(candidate: $candidate, ground: self::GROUND_LEGAL_HOLD);
		}

		return $this->refusalFor(candidate: $candidate);
	}//end erasureRefusal()

	/**
	 * Decide whether a parent's delete may cascade onto this record.
	 *
	 * A RETAINED RECORD STAYS LIVE EVEN WHEN ITS PARENT GOES. The cascade skips
	 * it and the parent delete still proceeds, so a retained child never blocks
	 * the delete that reached it.
	 *
	 * A record under a legal hold is answered by {@see self::heldCascadeRefusal()},
	 * which the cascade calls instead of this method: the hold applies on an
	 * ordinary schema that declares no archival annotation at all.
	 *
	 * @param string          $uuid             UUID of the cascade target.
	 * @param string|int|null $schemaIdentifier Schema identifier carried on the cascade target.
	 *
	 * @return array<string, mixed>|null The retained report, or null when the cascade may proceed.
	 *
	 * @spec openspec/specs/archival-annotation-vocabulary/spec.md
	 */
	#[\Override]
	public function cascadeRefusal(string $uuid, string|int|null $schemaIdentifier): ?array {
		return $this->refusalFor(
			candidate: new DeletionCandidate(uuid: $uuid, schema: $schemaIdentifier, register: null, operation: self::CONTEXT_CASCADE)
		);
	}//end cascadeRefusal()

	/**
	 * The report for a cascade target under an active legal hold: it stays, whatever its schema says.
	 *
	 * @param string          $uuid             UUID of the held cascade target.
	 * @param string|int|null $schemaIdentifier Schema identifier carried on the cascade target.
	 *
	 * @return array<string, mixed> The retained report, on the legal-hold ground.
	 *
	 * @spec openspec/specs/archival-annotation-vocabulary/spec.md
	 */
	#[\Override]
	public function heldCascadeRefusal(string $uuid, string|int|null $schemaIdentifier): array {
		return $this->report(
			candidate: new DeletionCandidate(uuid: $uuid, schema: $schemaIdentifier, register: null, operation: self::CONTEXT_CASCADE),
			ground: self::GROUND_LEGAL_HOLD
		);
	}//end heldCascadeRefusal()

	/**
	 * Build the refusal for one record, or null when it may be deleted.
	 *
	 * @param DeletionCandidate $candidate The record the delete reached.
	 *
	 * @return array<string, mixed>|null
	 */
	private function refusalFor(DeletionCandidate $candidate): ?array {
		$schema = $this->resolveSchema(schemaIdentifier: $candidate->schema);
		if ($schema === null) {
			return $this->unresolvedReport(candidate: $candidate);
		}

		// THE SINGLE DEFINITION OF "IS ARCHIVAL", asked here and nowhere else in
		// this class. Restating the condition is what let a test agree with
		// itself in openregister#3428; this guard has no opinion of its own.
		if ($schema->hasArchivalAnnotation() === false) {
			return null;
		}

		$report = $this->report(candidate: $candidate, ground: self::GROUND_ARCHIVAL);
		$report['schema'] = ($schema->getSlug() ?? (string)$schema->getId());

		return $report;
	}//end refusalFor()

	/**
	 * The refusal for a record whose schema could not be resolved: it is left alone.
	 *
	 * @param DeletionCandidate $candidate The record the delete reached.
	 *
	 * @return array<string, mixed> The report.
	 */
	private function unresolvedReport(DeletionCandidate $candidate): array {
		$this->lookup->logger->warning(
			message: '[ArchivalRetentionGuard] Left a record alone because its schema could not be resolved',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'uuid' => $candidate->uuid,
				'schema' => $candidate->schema,
				'operation' => $candidate->operation,
			]
		);

		return $this->report(candidate: $candidate, ground: self::GROUND_UNRESOLVED);
	}//end unresolvedReport()

	/**
	 * Resolve a schema identifier to its entity, unscoped and memoised.
	 *
	 * READ UNSCOPED, DELIBERATELY. Every caller here runs either as a cron with
	 * no session or as a privacy officer sweeping across tenants, so an RBAC- or
	 * tenant-scoped read would answer "not found" for a schema that plainly
	 * exists. Since the guard fails closed, that miss would refuse every row in
	 * the run and quietly stop the sweep.
	 *
	 * @param string|int|null $schemaIdentifier The raw identifier from the record.
	 *
	 * @return Schema|null The schema, or null when it cannot be resolved.
	 */
	private function resolveSchema(string|int|null $schemaIdentifier): ?Schema {
		if (in_array($schemaIdentifier, [null, '', 0], true) === true) {
			return null;
		}

		$key = (string)$schemaIdentifier;
		if (array_key_exists($key, $this->schemaMemo) === false) {
			$this->schemaMemo[$key] = $this->lookUpSchema(schemaIdentifier: $schemaIdentifier);
		}

		$memo = $this->schemaMemo[$key];
		if ($memo === false) {
			return null;
		}

		return $memo;
	}//end resolveSchema()

	/**
	 * Read one schema unscoped, or false when it cannot be read.
	 *
	 * @param string|int $schemaIdentifier The raw identifier from the record.
	 *
	 * @return Schema|false The schema, or false when it cannot be resolved.
	 */
	private function lookUpSchema(string|int $schemaIdentifier): Schema|false {
		try {
			return $this->lookup->schemaMapper->find($schemaIdentifier, _rbac: false, _multitenancy: false);
		} catch (\Throwable $e) {
			return false;
		}
	}//end lookUpSchema()

	/**
	 * Put the refusal into words a handler can pass on to the requester.
	 *
	 * The `message` answers the data subject: why the record is still there. The
	 * `action` tells the handler what to do about it, because a refusal nobody
	 * acts on is the same as a silent skip.
	 *
	 * The report names the schema as the candidate carried it; a caller that
	 * resolved the schema overwrites `schema` with its slug.
	 *
	 * @param DeletionCandidate $candidate The record the delete reached.
	 * @param string            $ground    One of the GROUND_* constants.
	 *
	 * @return array<string, mixed>
	 */
	private function report(DeletionCandidate $candidate, string $ground): array {
		$report = array_merge(
			['uuid' => $candidate->uuid, 'schema' => $candidate->schemaAsCarried(), 'ground' => $ground, 'operation' => $candidate->operation],
			self::WORDING[$candidate->operation][$ground]
		);

		if ($candidate->register !== null && $candidate->register !== '') {
			$report['register'] = (string)$candidate->register;
		}

		return $report;
	}//end report()

}//end class
