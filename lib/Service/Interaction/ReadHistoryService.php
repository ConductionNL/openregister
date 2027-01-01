<?php

/**
 * ReadHistoryService: every read of an object is registered here, and "what
 * did I open lately" is read back from the same record.
 *
 * One front door for read registration, two records behind it:
 *
 *  - the audit trail's `read` row, written for every audited read while the
 *    instance setting `retention.auditTrailsEnabled` is on;
 *  - the AVG processing log (verwerkingenlogging), written for every read of
 *    an object whose schema opts in with `x-openregister-processing.logReads`.
 *
 * The two keep their own storage on purpose. The processing log has legal
 * properties the audit trail does not share: it cannot be switched off with
 * the instance audit setting, a `_audit: false` internal load does not skip
 * it, it is pruned on its own retention, and only the FG/admin surface reads
 * it. Folding it into the audit trail would weaken at least the first of
 * those, so both are written through this class and neither changes shape.
 * See `openspec/changes/archive/2026-10-30-read-history-on-audit-trail/design.md`.
 *
 * The read side ("recently opened", the `_recent` lens) reads ONLY the audit
 * trail. The processing log is kept for accountability and is never read to
 * drive a convenience feature (doelbinding, AVG art. 5(1)(b)).
 *
 * Nothing is throttled on the write side. The old view table refreshed one
 * row at most once a minute; the audit trail is a legal record, so every
 * audited read stays its own row and the history collapses repeated reads at
 * query time instead.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Interaction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Interaction;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Compliance\ProcessingReadLogInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ProcessingReadsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ReadHistoryInterface;
use OCA\OpenRegister\Kernel\Contracts\ReadRuleResolverInterface;
use OCA\OpenRegister\Kernel\Contracts\AppSettingsInterface;
use OCA\OpenRegister\Kernel\Contracts\Compliance\ProcessingRead;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Register object reads and read one user's read history back.
 *
 * @spec openspec/specs/object-interactions/spec.md#requirement-recently-opened-is-read-from-the-audit-trail
 */
class ReadHistoryService implements ReadHistoryInterface, ProcessingReadsInterface {

	/**
	 * How many distinct objects one user's read history answers.
	 *
	 * The cap the old view table kept. It bounds the `_recent` lens, not the
	 * audit trail, which keeps every row for its own retention.
	 *
	 * @var integer
	 */
	public const HISTORY_LIMIT = 100;

	/**
	 * The audit action a read is recorded under.
	 *
	 * @var string
	 */
	public const READ_ACTION = 'read';

	/**
	 * Why the `_recent` lens is empty: the audit trail is switched off.
	 *
	 * @var string
	 */
	public const REASON_AUDIT_TRAIL_DISABLED = 'audit-trail-disabled';

	/**
	 * Why the `_recent` lens is empty: there is no user to answer for.
	 *
	 * @var string
	 */
	public const REASON_ANONYMOUS = 'anonymous';

	/**
	 * Why the `_recent` lens is empty: the read history could not be read.
	 *
	 * @var string
	 */
	public const REASON_UNAVAILABLE = ReadHistoryInterface::REASON_UNAVAILABLE;

	/**
	 * Recorded processing-log entries after which the log is flushed at once, so a
	 * long-running process (cron, an occ command) does not hold every entry until it ends.
	 *
	 * @var integer
	 */
	public const PENDING_READS_MAX = 100;

	/**
	 * Whether the end-of-request flush of the processing log is registered.
	 *
	 * @var boolean
	 */
	private bool $flushRegistered = false;

	/**
	 * Processing-log entries recorded since the last flush.
	 *
	 * @var integer
	 */
	private int $pendingReads = 0;

	/**
	 * Constructor.
	 *
	 * @param AuditTrailMapperInterface   $auditTrails The audit trail, which holds the read rows.
	 * @param AppSettingsInterface        $settings    Reads `retention.auditTrailsEnabled`.
	 * @param ContainerInterface $container   Resolves the processing log lazily.
	 * @param LoggerInterface    $logger      Logger.
	 * @param ReadRuleResolverInterface|null $readRules Names the read rule that granted a read; null names none.
	 */
	public function __construct(
		private readonly AuditTrailMapperInterface $auditTrails,
		private readonly AppSettingsInterface $settings,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
		private readonly ?ReadRuleResolverInterface $readRules = null,
	) {
	}//end __construct()

	/**
	 * Whether the audit trail records reads on this instance.
	 *
	 * Falls back to on when the setting cannot be read, the same posture
	 * `GetObject` always had: an unreadable setting must not silently stop
	 * the audit trail.
	 *
	 * @return boolean True when audit trails are enabled.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-every-user-facing-read-of-an-object-is-logged-as-a-read
	 */
	public function isAuditTrailEnabled(): bool {
		try {
			$retention = $this->settings->getRetentionSettingsOnly();
			return ($retention['auditTrailsEnabled'] ?? true) !== false;
		} catch (\Throwable $e) {
			return true;
		}

	}//end isAuditTrailEnabled()

	/**
	 * Register an audited read of an object on the audit trail.
	 *
	 * Builds the `read` row when the caller did not opt out (`$audit`) and the
	 * instance records audit trails; the row is written when the request ends,
	 * with every other read row of the request (AuditTrailMapper::deferRead()).
	 * A failed write is logged at error level.
	 *
	 * An internal load that must not be audited does not call this at all.
	 *
	 * @param ObjectEntity $object The object that was read.
	 *
	 * @return AuditTrail|null The row, written when the request ends, or null when none was due.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-every-user-facing-read-of-an-object-is-logged-as-a-read
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-a-read-entry-names-the-access-rule-that-let-the-reader-see-the-object
	 */
	#[\Override]
	public function registerAuditRead(ObjectEntity $object): ?AuditTrail {
		if ($this->isAuditTrailEnabled() === false) {
			return null;
		}

		// The rule that let the reader see the object, digested by the one helper every
		// read path shares; null when no rule mediated the read.
		$rule = $this->readRules?->resolve(object: $object);

		return $this->auditTrails->deferRead(object: $object, ruleDigest: $rule?->digest, ruleVersion: $rule?->version);

	}//end registerAuditRead()

	/**
	 * Register a read of an object on the AVG processing log.
	 *
	 * Delegates to the processing log (ProcessingReadLogInterface) unchanged:
	 * the schema opt-in, the attribution, the fallback activity, the subject
	 * identifier and the storage are all its own. Neither the instance audit setting nor a
	 * `_audit: false` flag reaches this path, because the processing log must
	 * record every processing of personal data (AVG art. 5(2), art. 30).
	 *
	 * Fail-soft, like the hook it replaces: a logging failure never breaks
	 * the read. The processing log keeps a failed flush buffered for retry.
	 *
	 * @param ObjectEntity $object The object that was read.
	 * @param string       $action `read` or `export`.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#requirement-reads-of-personal-data-are-registered-through-the-one-read-registration
	 */
	#[\Override]
	public function registerProcessingRead(ObjectEntity $object, string $action = self::READ_ACTION): void {
		try {
			$service = $this->container->get(ProcessingReadLogInterface::class);
			$service->recordRead(object: $object, read: new ProcessingRead(action: $action));
			$this->flushAtShutdown(recorded: 1);
		} catch (\Throwable $e) {
			$this->logger->debug(
				message: '[AVG] processing-log read hook skipped',
				context: ['exception' => $e->getMessage()]
			);
		}

	}//end registerProcessingRead()

	/**
	 * Register a list or search read on the AVG processing log.
	 *
	 * One collapsed entry per register and schema in the result, through
	 * ProcessingReadLogInterface::recordReadList, which applies the same `logReads`
	 * opt-in as a single read and carries the query parameters. A row that
	 * is a rendered array is read by its `@self` block; a row that names no
	 * uuid, register and schema cannot be attributed and is reported in the
	 * log rather than dropped silently. Fail-soft, like registerProcessingRead().
	 *
	 * @param array<int|string, mixed> $objects The listed objects: ObjectEntity or rendered arrays.
	 * @param ProcessingListRead       $read    The query parameters and the action of the read.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#requirement-reads-of-personal-data-are-registered-through-the-one-read-registration
	 */
	public function registerListRead(array $objects, ProcessingListRead $read): void {
		$groups = $this->groupedByTable(objects: $objects);
		if ($groups === []) {
			return;
		}

		try {
			$service = $this->container->get(ProcessingReadLogInterface::class);
			foreach ($groups as $group) {
				$service->recordReadList(objects: $group, read: new ProcessingRead(action: $read->action, query: $read->query));
			}

			$this->flushAtShutdown(recorded: count($groups));
		} catch (\Throwable $e) {
			$this->logger->debug(
				message: '[AVG] processing-log list read hook skipped',
				context: ['exception' => $e->getMessage()]
			);
		}

	}//end registerListRead()

	/**
	 * Flush the processing log once, when the request or run ends.
	 *
	 * Reads are only recorded while the response renders; this writes every
	 * pending entry in one batch afterwards. Fail-soft, like the registration:
	 * the processing log keeps a failed flush buffered for retry.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#scenario-one-request-flushes-as-one-batch
	 */
	public function flushProcessingLog(): void {
		$this->pendingReads = 0;
		try {
			$this->container->get(ProcessingReadLogInterface::class)->flush();
		} catch (\Throwable $e) {
			$this->logger->debug(
				message: '[AVG] processing-log flush skipped',
				context: ['exception' => $e->getMessage()]
			);
		}

	}//end flushProcessingLog()

	/**
	 * Register the one end-of-request flush of the processing log, and flush at once
	 * when PENDING_READS_MAX entries are waiting.
	 *
	 * @param int $recorded The entries just recorded.
	 *
	 * @return void
	 */
	private function flushAtShutdown(int $recorded): void {
		if ($this->flushRegistered === false) {
			$this->flushRegistered = true;
			register_shutdown_function([$this, 'flushProcessingLog']);
		}

		$this->pendingReads += $recorded;
		if ($this->pendingReads >= self::PENDING_READS_MAX) {
			$this->flushProcessingLog();
		}
	}//end flushAtShutdown()

	/**
	 * Register a list or search read with its query parameters, as a read.
	 *
	 * The object read path's door to registerListRead(): it names the query
	 * and no Processes type.
	 *
	 * @param array<int|string, mixed> $objects The listed objects: ObjectEntity or rendered arrays.
	 * @param array<string, mixed>     $query   The query parameters of the list or search.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#requirement-reads-of-personal-data-are-registered-through-the-one-read-registration
	 */
	#[\Override]
	public function registerQueriedRead(array $objects, array $query): void {
		$this->registerListRead(objects: $objects, read: new ProcessingListRead(query: $query));
	}//end registerQueriedRead()

	/**
	 * The listed rows as ObjectEntities grouped per register and schema; rows
	 * that cannot be attributed are counted and reported, not dropped silently.
	 *
	 * @param array<int|string, mixed> $objects The listed objects: ObjectEntity or rendered arrays.
	 *
	 * @return array<string, list<ObjectEntity>> The groups, keyed `register|schema`.
	 */
	private function groupedByTable(array $objects): array {
		$groups = [];
		$unattributed = 0;
		foreach ($objects as $row) {
			$object = $this->listedObject(row: $row);
			if ($object === null) {
				$unattributed++;
				continue;
			}

			$groups[$object->getRegister() . '|' . $object->getSchema()][] = $object;
		}

		if ($unattributed > 0) {
			$this->logger->warning(
				message: '[AVG] list read rows without uuid, register and schema were not processing-logged',
				context: ['rows' => $unattributed, 'of' => count($objects)]
			);
		}

		return $groups;

	}//end groupedByTable()

	/**
	 * A listed row as an ObjectEntity, or null when it cannot be attributed.
	 *
	 * @param mixed $row An ObjectEntity, or a rendered object array with an `@self` block.
	 *
	 * @return ObjectEntity|null The object.
	 */
	private function listedObject(mixed $row): ?ObjectEntity {
		if ($row instanceof ObjectEntity) {
			return $row;
		}

		$self = $this->selfBlockOf(row: $row);
		if ($this->isAttributable(self: $self) === false) {
			return null;
		}

		return $this->objectFromRendered(row: $row, self: $self);
	}//end listedObject()

	/**
	 * The `@self` block of a rendered row, or an empty block.
	 *
	 * @param mixed $row A listed row.
	 *
	 * @return array<string, mixed> The block.
	 */
	private function selfBlockOf(mixed $row): array {
		$self = [];
		if (is_array($row) === true && is_array($row['@self'] ?? null) === true) {
			$self = $row['@self'];
		}

		return $self;
	}//end selfBlockOf()

	/**
	 * Whether a `@self` block names a uuid (or id), a register and a schema.
	 *
	 * @param array<string, mixed> $self The `@self` block.
	 *
	 * @return bool
	 */
	private function isAttributable(array $self): bool {
		$uuid = ($self['uuid'] ?? $self['id'] ?? null);
		if (is_scalar($uuid) === false || is_scalar($self['register'] ?? null) === false || is_scalar($self['schema'] ?? null) === false) {
			return false;
		}

		return true;
	}//end isAttributable()

	/**
	 * A rendered row as an ObjectEntity: its `@self` identity and organisation, and its data.
	 *
	 * @param array<string, mixed> $row  The rendered row.
	 * @param array<string, mixed> $self Its attributable `@self` block.
	 *
	 * @return ObjectEntity The object.
	 */
	private function objectFromRendered(array $row, array $self): ObjectEntity {
		$data = $row;
		unset($data['@self']);

		$object = new ObjectEntity();
		$object->setUuid((string)($self['uuid'] ?? $self['id'] ?? null));
		$object->setRegister((string)$self['register']);
		$object->setSchema((string)$self['schema']);
		if (is_scalar($self['organisation'] ?? null) === true) {
			$object->setOrganisation((string)$self['organisation']);
		}

		$object->setObject($data);
		return $object;
	}//end objectFromRendered()

	/**
	 * Resolve the `_recent` lens for one caller.
	 *
	 * Answers whether the lens can answer at all, why not when it cannot, and
	 * the caller's history when it can. The audit trail switched off is an
	 * empty lens with a reason, never a shadow log kept elsewhere.
	 *
	 * @param string|null $userId The caller's uid, or null when anonymous.
	 *
	 * @return array{available: bool, reason: string|null, views: array<string, string>}
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-the-recent-lens-says-why-it-is-empty
	 * @spec openspec/specs/object-interactions/spec.md#requirement-recently-opened-is-read-from-the-audit-trail
	 */
	#[\Override]
	public function resolveRecentLens(?string $userId): array {
		if ($userId === null || $userId === '') {
			return ['available' => false, 'reason' => self::REASON_ANONYMOUS, 'views' => []];
		}

		if ($this->isAuditTrailEnabled() === false) {
			return ['available' => false, 'reason' => self::REASON_AUDIT_TRAIL_DISABLED, 'views' => []];
		}

		return $this->recentViewsOf(userId: $userId);
	}//end resolveRecentLens()

	/**
	 * The caller's read history from the audit trail, as a lens.
	 *
	 * @param string $userId The caller's uid.
	 *
	 * @return array{available: bool, reason: string|null, views: array<string, string>}
	 */
	private function recentViewsOf(string $userId): array {
		// Distinct objects, each with the moment of its latest audited read,
		// newest first. A row tombstoned by retention has an empty `user`, so
		// it drops out of every history on its own.
		try {
			$views = $this->auditTrails->findLatestReadsByUser(userId: $userId, limit: self::HISTORY_LIMIT);
		} catch (\Throwable $e) {
			$this->logger->warning(
				message: '[ReadHistoryService] read history lookup failed',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()]
			);
			return ['available' => false, 'reason' => self::REASON_UNAVAILABLE, 'views' => []];
		}

		return ['available' => true, 'reason' => null, 'views' => $views];

	}//end recentViewsOf()
}//end class
