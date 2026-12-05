<?php

/**
 * TimelineVisibilityService — decides which side of the counter a timeline
 * entry belongs on.
 *
 * Every entry on an object's timeline (a note, an audit row, an NC Activity
 * row, a file event, a mail row) carries a `visibility` of `internal` or
 * `public`. A missing flag reads as `internal`, so a note written before the
 * flag existed can never surface on a citizen's screen.
 *
 * Three things live here, because notes and the merged feed both need them:
 * normalising the value, deciding whether the caller may set it (`update` on
 * the object), and writing the audit entry when it changes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service;

use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineAudience;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionCheckInterface;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Visibility decisions for timeline entries.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 */
class TimelineVisibilityService implements TimelineVisibilityServiceInterface {

	/**
	 * The audit action written when a note's flag changes.
	 *
	 * @var string
	 */
	public const AUDIT_ACTION = 'note.visibility.changed';

	/**
	 * The leaves whose rows are timeline entries.
	 *
	 * @var array<int,string>
	 */
	public const TIMELINE_INTEGRATIONS = ['notes', 'activity'];

	/**
	 * The groups of each reader seen in this process, read once per reader.
	 *
	 * @var array<string,array<int,string>>
	 */
	private array $readerGroups = [];

	/**
	 * Constructor.
	 *
	 * @param TimelineVisibilityPlatform $platform          The schema mapper, the caller's session and the logger.
	 * @param PermissionCheckInterface   $permissionHandler Canonical RBAC verdict.
	 * @param AuditTrailMapperInterface  $auditTrailMapper  Writes the audit entry on a change.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly TimelineVisibilityPlatform $platform,
		private readonly PermissionCheckInterface $permissionHandler,
		private readonly AuditTrailMapperInterface $auditTrailMapper,
	) {
	}//end __construct()

	/**
	 * Normalise any incoming value to one of the two flags.
	 *
	 * Anything that is not exactly `public` reads as `internal`: the default is
	 * applied at read time as well as at write time, so an entry stored before
	 * the flag existed, or with a value from a future vocabulary, stays behind
	 * the counter.
	 *
	 * @param string|null $value The raw value, from a payload or from storage.
	 *
	 * @return string Either `internal` or `public`.
	 *
	 * @spec openspec/changes/timeline-entry-visibility/specs/object-interactions/spec.md
	 */
	public function normalise(?string $value): string {
		if (is_string($value) === false) {
			return self::INTERNAL;
		}

		if (strtolower(trim($value)) === self::PUBLIC_ENTRY) {
			return self::PUBLIC_ENTRY;
		}

		return self::INTERNAL;
	}//end normalise()

	/**
	 * Whether a raw value names a valid flag at all.
	 *
	 * A payload carrying `visibility: "intern"` is a caller mistake, not a
	 * silent internal: the controller answers 400 rather than storing a value
	 * the caller did not mean.
	 *
	 * @param string|null $value The raw value from a payload.
	 *
	 * @return boolean True when the value is `internal` or `public`.
	 *
	 * @spec openspec/changes/timeline-entry-visibility/specs/object-interactions/spec.md
	 */
	public function isKnownValue(?string $value): bool {
		if (is_string($value) === false) {
			return false;
		}

		return in_array(strtolower(trim($value)), [self::INTERNAL, self::PUBLIC_ENTRY], true);
	}//end isKnownValue()

	/**
	 * Whether the caller may set or change the flag on this object's entries.
	 *
	 * The right to publish an entry is the right to update the object: a
	 * reader never holds it, and the portal's subject-scoped reader never
	 * holds it either. Fails CLOSED — a schema that cannot be resolved is a
	 * refusal, never an allow.
	 *
	 * @param ObjectEntity|null $object The object the entry hangs on.
	 *
	 * @return boolean True when the caller holds `update` on the object.
	 *
	 * @spec openspec/changes/timeline-entry-visibility/specs/object-interactions/spec.md
	 */
	public function mayManage(?ObjectEntity $object): bool {
		return $this->holds(object: $object, action: 'update');
	}//end mayManage()

	/**
	 * Whether the caller manages this object.
	 *
	 * A second verdict beside {@see mayManage()} because rewriting what a note
	 * SAYS is not the same right as deciding who may read it. A note is a
	 * signed statement by its author: a colleague with `update` moves it
	 * across the counter but never rewrites it, while somebody who manages the
	 * object may. Fails CLOSED for the same reason.
	 *
	 * @param ObjectEntity|null $object The object the note hangs on.
	 *
	 * @return boolean True when the caller holds `manage` on the object.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function mayManageObject(?ObjectEntity $object): bool {
		return $this->holds(object: $object, action: 'manage');
	}//end mayManageObject()

	/**
	 * Ask the canonical RBAC handler for one action on one object.
	 *
	 * @param ObjectEntity|null $object The object being acted on.
	 * @param string            $action The permission asked for.
	 *
	 * @return boolean True when the caller holds it.
	 *
	 * @spec openspec/changes/timeline-entry-visibility/specs/object-interactions/spec.md
	 */
	private function holds(?ObjectEntity $object, string $action): bool {
		if ($object === null) {
			return false;
		}

		try {
			$schema = $this->platform->schemaMapper->find(
				id: (string)$object->getSchema(),
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable $e) {
			$this->platform->logger->warning(
				'[TimelineVisibilityService] Schema for object ' . (string)$object->getUuid()
					. ' could not be resolved; refusing ' . $action,
				['exception' => $e]
			);
			return false;
		}

		$userId = null;
		$user = $this->platform->userSession->getUser();
		if ($user !== null) {
			$userId = $user->getUID();
		}

		return $this->permissionHandler->hasPermission(
			ask: (new PermissionAsk(schema: $schema, action: $action))
				->askedBy(userId: $userId, objectOwner: $object->getOwner())
				->about(object: $object, register: null),
			_rbac: true
		);
	}//end holds()

	/**
	 * The filter a read actually gets, whatever it asked for.
	 *
	 * A caller without `update` on the object is served the public view even
	 * when the query parameter is absent or says `internal`, so the filter
	 * cannot be bypassed by omitting it. A caller with `update` gets the
	 * filter it asked for, and no filter when it asked for none.
	 *
	 * @param ObjectEntity|null $object    The object whose timeline is read.
	 * @param string|null       $requested The `visibility` query parameter, when given.
	 *
	 * @return string|null `public`, `internal`, or null for the unfiltered view.
	 *
	 * @spec openspec/changes/timeline-entry-visibility/specs/integration-activity/spec.md
	 */
	public function effectiveFilter(?ObjectEntity $object, ?string $requested): ?string {
		if ($this->mayManage(object: $object) === false) {
			return self::PUBLIC_ENTRY;
		}

		return $this->requestedFilter(requested: $requested);
	}//end effectiveFilter()

	/**
	 * The filter a caller with `update` asked for, or null when it asked for none it could mean.
	 *
	 * @param string|null $requested The `visibility` query parameter, when given.
	 *
	 * @return string|null `public`, `internal`, or null for the unfiltered view.
	 */
	private function requestedFilter(?string $requested): ?string {
		if ($this->isKnownValue(value: $requested) === false) {
			return null;
		}

		return $this->normalise(value: $requested);
	}//end requestedFilter()

	/**
	 * Keep only the rows a filter admits.
	 *
	 * Rows are read through {@see normalise()}, so a row that never declared a
	 * flag counts as internal here too.
	 *
	 * @param array<int,array<string,mixed>> $rows   Timeline rows.
	 * @param string|null                    $filter The effective filter, or null for everything.
	 *
	 * @return array<int,mixed> The admitted rows, re-indexed.
	 *
	 * @spec openspec/changes/timeline-entry-visibility/specs/integration-activity/spec.md
	 */
	public function filterRows(array $rows, ?string $filter): array {
		$rows = $this->withinAudience(rows: $rows);
		if ($filter === null) {
			return $rows;
		}

		$wanted = $this->normalise(value: $filter);

		return array_values(
			array_filter(
				$rows,
				fn (mixed $row): bool => $this->normalise(value: $this->declaredVisibility(row: $row)) === $wanted
			)
		);
	}//end filterRows()

	/**
	 * Whether the current reader is in one of the groups an entry is for.
	 *
	 * @param array<int,string> $audienceGroups The entry's groups.
	 *
	 * @return boolean True for no groups, or a reader in one of them.
	 *
	 * @spec openspec/changes/a-timeline-entry-for-named-groups-only/specs/object-interactions/spec.md
	 */
	public function readerMayRead(array $audienceGroups): bool {
		$audienceGroups = array_values(array_filter($audienceGroups, 'is_string'));
		if ($audienceGroups === []) {
			return true;
		}

		$reader = (string) $this->platform->userSession->getUser()?->getUID();
		if (isset($this->readerGroups[$reader]) === false) {
			$this->readerGroups[$reader] = (new TimelineAudience(userSession: $this->platform->userSession, groups: $this->platform->groups))->readerGroups();
		}

		return array_intersect($audienceGroups, $this->readerGroups[$reader]) !== [];
	}//end readerMayRead()

	/**
	 * Drop the rows that name groups the reader is in none of; rows that name none stay as they are.
	 *
	 * @param array<int,mixed> $rows Timeline rows.
	 *
	 * @return array<int,mixed> The rows, re-indexed only when one was dropped.
	 *
	 * @spec openspec/changes/a-timeline-entry-for-named-groups-only/specs/object-interactions/spec.md
	 */
	private function withinAudience(array $rows): array {
		$kept = array_filter(
			$rows,
			fn (mixed $row): bool => is_array($row) === false || $this->readerMayRead(audienceGroups: (array) ($row['audienceGroups'] ?? []))
		);
		if (count($kept) === count($rows)) {
			return $rows;
		}

		return array_values($kept);
	}//end withinAudience()

	/**
	 * The visibility a timeline row declares, when it declares one as a string.
	 *
	 * @param mixed $row A timeline row.
	 *
	 * @return string|null The declared value, or null.
	 */
	private function declaredVisibility(mixed $row): ?string {
		if (is_array($row) === true && isset($row['visibility']) === true
			&& is_string($row['visibility']) === true
		) {
			return $row['visibility'];
		}

		return null;
	}//end declaredVisibility()

	/**
	 * Whether a leaf renders timeline entries and is therefore filtered.
	 *
	 * The two leaves that draw the timeline are notes and activity. Every other
	 * leaf answers exactly as it did: a file list or a deck board is not a
	 * timeline entry, and treating one as internal would empty a reader's
	 * screen for no gain.
	 *
	 * @param string $integrationId The leaf id being listed.
	 *
	 * @return boolean True when the leaf's rows carry a timeline visibility.
	 *
	 * @spec openspec/changes/timeline-entry-visibility/specs/integration-activity/spec.md
	 */
	public function isTimelineIntegration(string $integrationId): bool {
		return in_array(strtolower(trim($integrationId)), self::TIMELINE_INTEGRATIONS, true);
	}//end isTimelineIntegration()

	/**
	 * Record a note's move across the counter on the object's audit trail.
	 *
	 * Nothing is written when the normalised value did not move. A failed write
	 * is logged loudly and answers false: the flag has already been written, and
	 * losing the trail entry must not lose the change itself.
	 *
	 * @param ObjectEntity       $object The object the note hangs on.
	 * @param NoteVisibilityMove $move   The note and its values before and after.
	 *
	 * @return boolean True when an audit entry was written.
	 *
	 * @spec openspec/changes/timeline-entry-visibility/specs/object-interactions/spec.md
	 */
	public function auditNoteMove(ObjectEntity $object, NoteVisibilityMove $move): bool {
		$context = ['noteId' => $move->noteId, 'from' => $this->normalise(value: $move->from), 'to' => $this->normalise(value: $move->to)];
		if ($context['from'] === $context['to']) {
			return false;
		}

		try {
			$this->auditTrailMapper->recordObjectEvent(event: new ObjectAuditEvent(object: $object, action: self::AUDIT_ACTION, context: $context));
		} catch (Throwable $e) {
			$this->platform->logger->error(
				'[TimelineVisibilityService] Visibility of note ' . $move->noteId . ' moved from ' . $context['from']
					. ' to ' . $context['to'] . ' but the audit entry could not be written',
				['exception' => $e]
			);
			return false;
		}

		return true;
	}//end auditNoteMove()

	/**
	 * Record another timeline event (e.g. an entry's withdrawal) on the object's audit trail.
	 *
	 * A failed write is logged and answers false; it never throws, so losing the trail
	 * entry never loses the change it records.
	 *
	 * @param ObjectEntity         $object  The object the entry hangs on.
	 * @param string               $action  The audit action.
	 * @param array<string, mixed> $context The audit context.
	 *
	 * @return boolean True when an audit entry was written.
	 *
	 * @spec openspec/changes/object-archive-state/specs/object-lifecycle/spec.md#requirement-a-record-closes-to-new-entries-and-an-entry-can-be-withdrawn-or-locked-req-oas-006
	 */
	public function auditTimelineEvent(ObjectEntity $object, string $action, array $context): bool {
		try {
			$this->auditTrailMapper->recordObjectEvent(event: new ObjectAuditEvent(object: $object, action: $action, context: $context));
		} catch (Throwable $e) {
			$this->platform->logger->warning('[TimelineVisibilityService] The timeline event ' . $action . ' could not be audited', ['exception' => $e]);
			return false;
		}

		return true;
	}//end auditTimelineEvent()
}//end class
