<?php

/**
 * AVG / GDPR per-access processing-log service (verwerkingenlogging).
 *
 * Records WHO read or exported WHICH personal-data object WHEN, for
 * schemas that opt in via the `x-openregister-processing` annotation
 * (`logReads: true`). This closes the read-access accountability gap
 * the hash-chained audit trail never covered (it only records writes);
 * AVG Art 5(2) / Art 30 and the VNG Logging Verwerkingen standard
 * require a record of every processing, including raadplegen.
 *
 * Design contract (design.md D3–D6):
 *   - Opt-in per schema: schemas without `logReads: true` are NEVER
 *     touched — read volume on non-person-bearing schemas is pure cost
 *     with no AVG meaning.
 *   - Fail-soft: every public method swallows its own errors. A logging
 *     failure MUST NOT break or materially slow the primary read; the
 *     object load always completes.
 *   - Buffered emission: entries accumulate in an in-request buffer and
 *     are flushed as one batched write (`flush()`), keeping the hot read
 *     path free of per-row synchronous inserts.
 *   - Flagged fallback: when attribution does not resolve, the entry is
 *     attributed to the seeded `niet-geclassificeerde-verwerking`
 *     activity rather than dropped — nothing on an opted-in schema is
 *     silently unlogged.
 *
 * Writes are NOT logged here; they remain on the audit trail (which
 * already stamps `processingActivityId`). The per-subject inzage extract
 * joins both records.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\ProcessingLogEntry;
use OCA\OpenRegister\Db\ProcessingLogMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Compliance\ProcessingRead;
use OCA\OpenRegister\Kernel\Contracts\Compliance\ProcessingReadLogInterface;
use OCA\OpenRegister\Service\Gdpr\ProcessingAnnotationReader;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Buffered, fail-soft processing-log writer for object reads/exports.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 *
 * @spec openspec/specs/avg-verwerkingsregister/spec.md
 */
class ProcessingLogService implements ProcessingReadLogInterface {

	/**
	 * Annotation key carrying the new declarative processing dialect.
	 *
	 * @var string
	 */
	public const ANNOTATION_KEY = ProcessingAnnotationReader::ANNOTATION_KEY;

	/**
	 * Legacy single-string attribution annotation (shorthand).
	 *
	 * @var string
	 */
	public const LEGACY_ANNOTATION_KEY = ProcessingAnnotationReader::LEGACY_ANNOTATION_KEY;

	/**
	 * Code of the per-organisation seeded flagged fallback activity.
	 *
	 * @var string
	 */
	public const FALLBACK_CODE = 'niet-geclassificeerde-verwerking';

	/**
	 * The largest list result whose entry carries per-object identifiers.
	 *
	 * @var int
	 */
	public const LIST_IDENTIFIER_LIMIT = 100;

	/**
	 * In-request buffer of pending entries (flushed after the response).
	 *
	 * @var array<int, ProcessingLogEntry>
	 */
	private array $buffer = [];

	/**
	 * Constructor.
	 *
	 * @param ProcessingLogMapperInterface $logMapper Append-only log mapper.
	 * @param ProcessingLogLookups $lookups The schema annotations and the processing activities an entry is built from.
	 * @param IUserSession $userSession Actor identity.
	 * @param LoggerInterface $logger Fail-soft diagnostics.
	 */
	public function __construct(
		private readonly ProcessingLogMapperInterface $logMapper,
		private readonly ProcessingLogLookups $lookups,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * Record a single object read/export if its schema opts in.
	 *
	 * Fail-soft: never throws. Buffers the entry; nothing is written to
	 * the database until `flush()` runs.
	 *
	 * @param ObjectEntity   $object The object being processed.
	 * @param ProcessingRead $read   The read: action, channel and actor.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md
	 */
	#[\Override]
	public function recordRead(ObjectEntity $object, ProcessingRead $read): void {
		try {
			$this->captureRead(object: $object, read: $read);
		} catch (\Throwable $e) {
			// Fail-soft: logging never breaks the read.
			$this->logger->debug(message: '[AVG] processing-log capture skipped', context: ['exception' => $e->getMessage()]);
		}
	}//end recordRead()

	/**
	 * Buffer the entry for one object read when its schema or register opted in.
	 *
	 * @param ObjectEntity   $object The object read.
	 * @param ProcessingRead $read   The read.
	 *
	 * @return void
	 */
	private function captureRead(ObjectEntity $object, ProcessingRead $read): void {
		$run = $this->startRun(read: $read, objects: [$object]);
		if ($run === null) {
			return;
		}

		$entry = $this->newEntry(run: $run);
		$this->describeSingleObject(entry: $entry, object: $object, config: $run->config);

		$this->buffer[] = $entry;
	}//end captureRead()

	/**
	 * Put the one object a read touched, and its data subject, on its entry.
	 *
	 * @param ProcessingLogEntry $entry  The entry to fill.
	 * @param ObjectEntity  $object The object read.
	 * @param array         $config The processing-log config of the schema or register.
	 *
	 * @return void
	 */
	private function describeSingleObject(ProcessingLogEntry $entry, ObjectEntity $object, array $config): void {
		$subject = $this->extractSubject(object: $object, config: $config);
		$entry->setObjectUuid((string)$object->getUuid());
		$entry->setSubjectIdType($subject['type']);
		$entry->setSubjectIdValue($subject['value']);
		$entry->setObjectCount(1);
		$entry->setConfidential(false);
		$entry->setOrganisationId((string)$object->getOrganisation());
	}//end describeSingleObject()

	/**
	 * The capture of a read when its first object's schema or register logs reads; null otherwise.
	 *
	 * @param ProcessingRead           $read    The read.
	 * @param array<int|string, mixed> $objects The objects read.
	 *
	 * @return ReadCaptureRun|null
	 */
	private function startRun(ProcessingRead $read, array $objects): ?ReadCaptureRun {
		$anchor = $this->listAnchor(objects: $objects);
		if ($anchor === null) {
			return null;
		}

		$config = $this->readLoggingConfig(anchor: $anchor);
		if ($config === null) {
			return null;
		}

		return new ReadCaptureRun(read: $read, anchor: $anchor, objects: $objects, config: $config);
	}//end startRun()

	/**
	 * The processing configuration of an object's schema/register, when it logs reads; null otherwise.
	 *
	 * @param ObjectEntity $anchor The object whose schema and register decide.
	 *
	 * @return array<string, mixed>|null
	 */
	private function readLoggingConfig(ObjectEntity $anchor): ?array {
		$resolver = new ProcessingConfigResolver(catalog: $this->lookups->catalog);
		$config   = $resolver->resolve(schemaId: $anchor->getSchema(), registerId: $anchor->getRegister());
		if ($config === null || ($config['logReads'] ?? false) !== true) {
			return null;
		}

		return $config;
	}//end readLoggingConfig()

	/**
	 * A new entry with the attribution, action, actor, channel, register and schema set, in that order.
	 *
	 * @param ReadCaptureRun $run The capture.
	 *
	 * @return ProcessingLogEntry
	 */
	private function newEntry(ReadCaptureRun $run): ProcessingLogEntry {
		$activityUuid = (new ProcessingAttribution(vrwMapper: $this->lookups->activities))->activityUuid(run: $run);

		$entry = new ProcessingLogEntry();
		$entry->setActivityId($activityUuid);
		$entry->setAction($run->read->action);
		$entry->setActor($run->read->actor ?? $this->currentActor());
		$entry->setChannel($run->read->channel ?? $this->detectChannel());
		$entry->setRegisterId((string)$run->anchor->getRegister());
		$entry->setSchemaId((string)$run->anchor->getSchema());

		return $entry;
	}//end newEntry()

	/**
	 * Record a single collapsed entry for a list/search result.
	 *
	 * Fail-soft: never throws.
	 *
	 * @param array<int, ObjectEntity> $objects The list result.
	 * @param ProcessingRead           $read    The read: action, channel, actor and query.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md
	 */
	#[\Override]
	public function recordReadList(array $objects, ProcessingRead $read): void {
		try {
			$this->captureReadList(objects: $objects, read: $read);
		} catch (\Throwable $e) {
			$this->logger->debug(message: '[AVG] processing-log list capture skipped', context: ['exception' => $e->getMessage()]);
		}
	}//end recordReadList()

	/**
	 * Buffer one entry for a list read when the first object's schema or register opted in.
	 *
	 * @param array<int|string, mixed> $objects The objects read.
	 * @param ProcessingRead           $read    The read.
	 *
	 * @return void
	 */
	private function captureReadList(array $objects, ProcessingRead $read): void {
		$run = $this->startRun(read: $read, objects: $objects);
		if ($run === null) {
			return;
		}

		$entry = $this->newEntry(run: $run);
		$this->completeListEntry(entry: $entry, run: $run);

		$this->buffer[] = $entry;
	}//end captureReadList()

	/**
	 * The object a list read is anchored on: the first one, when it is an entity.
	 *
	 * @param array<int|string, mixed> $objects The objects read.
	 *
	 * @return ObjectEntity|null
	 */
	private function listAnchor(array $objects): ?ObjectEntity {
		if ($objects === []) {
			return null;
		}

		// Anchor on the first object to resolve schema/register opt-in.
		$first = $objects[array_key_first($objects)];
		if (($first instanceof ObjectEntity) === false) {
			return null;
		}

		return $first;
	}//end listAnchor()

	/**
	 * Set the list fields: count, confidentiality, organisation, query and (up to the cap) identifiers.
	 *
	 * @param ProcessingLogEntry $entry The entry being built.
	 * @param ReadCaptureRun     $run   The capture: anchor, objects, configuration and query.
	 *
	 * @return void
	 */
	private function completeListEntry(ProcessingLogEntry $entry, ReadCaptureRun $run): void {
		$entry->setObjectCount(count($run->objects));
		$entry->setConfidential(false);
		$entry->setOrganisationId((string)$run->anchor->getOrganisation());
		$entry->setQueryParams($run->read->query);
		if (count($run->objects) <= self::LIST_IDENTIFIER_LIMIT) {
			$this->attachListIdentifiers(entry: $entry, run: $run);
		}
	}//end completeListEntry()

	/**
	 * Put every object's uuid, and each subject identifier found, on a list entry.
	 *
	 * @param ProcessingLogEntry $entry The collapsed entry.
	 * @param ReadCaptureRun     $run   The capture: the objects read and the configuration.
	 *
	 * @return void
	 */
	private function attachListIdentifiers(ProcessingLogEntry $entry, ReadCaptureRun $run): void {
		$uuids = [];
		$subjects = [];
		foreach ($run->objects as $object) {
			$uuids[] = (string)$object->getUuid();
			$subject = $this->extractSubject(object: $object, config: $run->config);
			if ($subject['type'] !== null) {
				$subjects[] = ['type' => $subject['type'], 'value' => (string)$subject['value']];
			}
		}

		$entry->setObjectUuids($uuids);
		$entry->setSubjectIds($subjects);
	}//end attachListIdentifiers()

	/**
	 * Flush the in-request buffer as one batched append.
	 *
	 * Fail-soft: on a flush failure the buffer is retained so a caller /
	 * background retry can attempt it again; the primary action is never
	 * affected because flush runs after the response.
	 *
	 * @return int Number of entries persisted (0 on failure or empty buffer).
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md
	 */
	#[\Override]
	public function flush(): int {
		if ($this->buffer === []) {
			return 0;
		}

		try {
			$count = $this->logMapper->insertBatch(entries: $this->buffer);
			$this->buffer = [];
			return $count;
		} catch (\Throwable $e) {
			$pending = ['exception' => $e->getMessage(), 'pending' => count($this->buffer)];
			$this->logger->error(message: '[AVG] processing-log flush failed; entries retained for retry', context: $pending);
			return 0;
		}
	}//end flush()

	/**
	 * Number of entries currently buffered (test/diagnostic helper).
	 *
	 * @return int
	 *
	 * @spec exclude Test/diagnostic accessor for the in-request buffer; no behaviour.
	 */
	public function pendingCount(): int {
		return count($this->buffer);
	}//end pendingCount()


	/**
	 * Extract the data-subject identifier from the object, using the
	 * schema-declared `subjectIdFields` map (`{ "BSN": "bsn" }`).
	 *
	 * @param ObjectEntity $object The read object.
	 * @param array<string, mixed> $config Normalised processing config.
	 *
	 * @return array{type: string|null, value: string|null}
	 */
	private function extractSubject(ObjectEntity $object, array $config): array {
		$fields = $this->asArray(value: ($config['subjectIdFields'] ?? null));
		$data   = $object->getObject();
		foreach ($fields as $idType => $fieldName) {
			$value = ($data[$fieldName] ?? null);
			if (is_scalar($value) === true && (string)$value !== '') {
				return ['type' => (string)$idType, 'value' => (string)$value];
			}
		}

		return ['type' => null, 'value' => null];
	}//end extractSubject()

	/**
	 * Current actor identifier — NC user id, or `system` when none.
	 *
	 * @return string
	 */
	private function currentActor(): string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return 'system';
		}

		return $user->getUID();
	}//end currentActor()

	/**
	 * Best-effort channel detection from the runtime.
	 *
	 * @return string One of ui | api | public | background.
	 */
	private function detectChannel(): string {
		if (class_exists('\OC', false) === true && \OC::$CLI === true) {
			return 'background';
		}

		if ($this->userSession->getUser() === null) {
			return 'public';
		}

		return 'ui';
	}//end detectChannel()


	/**
	 * Coerce a value to an array, returning an empty array when it is not one.
	 *
	 * @param mixed $value Candidate value.
	 *
	 * @return array<array-key, mixed>
	 */
	private function asArray($value): array {
		if (is_array($value) === true) {
			return $value;
		}

		return [];
	}//end asArray()
}//end class
