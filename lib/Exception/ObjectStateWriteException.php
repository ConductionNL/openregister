<?php

/**
 * OpenRegister ObjectStateWriteException
 *
 * The refusal an archived or frozen object answers a write with.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Exception
 * @package  OCA\OpenRegister\Exception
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

namespace OCA\OpenRegister\Exception;

use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use Throwable;

/**
 * Thrown when an object's state refuses a write to its data.
 *
 * Two states raise it, and the message says which: archived, where the object
 * has also left the working views, and frozen, where it has not. Both refuse
 * every write to the object's own data and both keep accepting the state's own
 * reversal, the retention machinery and a legal hold.
 *
 * The refusal names the state, the person who put the object into it and the
 * time, because "this object is read-only" is not a debuggable answer. A flow
 * whose write step is turned away records the same sentence, which is how a
 * run that was archived out from under it becomes readable rather than
 * mysterious.
 *
 * HTTP 409 Conflict, not 423 Locked: a lock is a temporary hold another writer
 * will release, an archive is a decision about the record. Mapping both to 423
 * would tell a client to wait and retry on a state nobody is going to release.
 *
 * @category Exception
 * @package  OCA\OpenRegister\Exception
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-05-object-archive-state/specs/object-lifecycle/spec.md
 */
class ObjectStateWriteException extends Exception {

	/**
	 * The HTTP status controllers MUST map this exception to.
	 *
	 * A constant rather than the exception's `code`, matching
	 * {@see LockedException::HTTP_STATUS}: `getCode()` is an application error
	 * code, not an HTTP status.
	 *
	 * @var integer
	 */
	public const HTTP_STATUS = 409;

	/**
	 * The refusal sentences, for callers that list translatable messages
	 * without reaching into the marker that fills them in.
	 *
	 * @var string
	 */
	public const ARCHIVED_TEMPLATE = ObjectStateMarker::ARCHIVED_TEMPLATE;

	/**
	 * The refusal for an object frozen on entering a state.
	 *
	 * @var string
	 */
	public const FROZEN_ON_STATE_TEMPLATE = ObjectStateMarker::FROZEN_ON_STATE_TEMPLATE;

	/**
	 * The refusal for an object frozen without a state.
	 *
	 * @var string
	 */
	public const FROZEN_TEMPLATE = ObjectStateMarker::FROZEN_TEMPLATE;

	/**
	 * The state that refused: `archived` or `frozen`.
	 *
	 * @var string|null
	 */
	private ?string $state = null;

	/**
	 * Who put the object into that state.
	 *
	 * @var string|null
	 */
	private ?string $actor = null;

	/**
	 * When they did, as an ISO 8601 string.
	 *
	 * @var string|null
	 */
	private ?string $occurredAt = null;

	/**
	 * Why the object was put into that state, as the marker recorded it.
	 *
	 * @var string|null
	 */
	private ?string $reason = null;

	/**
	 * Build the refusal for an archived object.
	 *
	 * Built here, from the entity's own accessors, so every guard refuses in
	 * the same words and names the same archive. A second guard spelling its
	 * own sentence is how two doors to the same object end up disagreeing.
	 *
	 * The CONDITION is not restated here: a caller asks
	 * {@see ObjectEntity::isArchived()} and, only once that has said yes, asks
	 * this factory for the refusal.
	 *
	 * @param ObjectEntity $object The archived object.
	 *
	 * @return self The refusal naming the archive, the archiver and the time.
	 *
	 * @spec openspec/changes/archive/2026-12-05-object-archive-state/specs/object-lifecycle/spec.md
	 */
	public static function archived(ObjectEntity $object): self {
		$marker = new ObjectStateMarker(marker: ($object->getArchived() ?? []));

		return self::refusal(state: 'archived', marker: $marker);
	}//end archived()

	/**
	 * Build the refusal for a frozen object.
	 *
	 * Names the lifecycle state that declared the freeze when a state did,
	 * because "frozen by the system" is what an unexplained refusal reads as
	 * when a phase closing froze the record and nobody clicked anything.
	 *
	 * @param ObjectEntity $object The frozen object.
	 *
	 * @return self The refusal naming the freeze, its actor and the time.
	 *
	 * @spec openspec/changes/archive/2026-12-05-object-archive-state/specs/object-lifecycle/spec.md
	 */
	public static function frozen(ObjectEntity $object): self {
		$marker = new ObjectStateMarker(marker: ($object->getFrozen() ?? []));

		return self::refusal(state: 'frozen', marker: $marker);
	}//end frozen()

	/**
	 * A refusal of a content write to a preserved (statisch) object.
	 *
	 * The preservation marker is the object's archival metadata, where the
	 * state lives, so there is no `by`/`at` to name; the message names the
	 * state and that references still resolve (REQ-APS-006).
	 *
	 * @param ObjectEntity $object The object being written.
	 *
	 * @return self The refusal.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-preservation-regime-sits-between-active-and-transferred-req-aps-006
	 */
	public static function preserved(ObjectEntity $object): self {
		$marker = new ObjectStateMarker(marker: ($object->getTmlo() ?? []));

		return self::refusal(state: 'preserved', marker: $marker);
	}//end preserved()

	/**
	 * The state that refused the write.
	 *
	 * @return string|null `archived`, `frozen`, or null when not built by a factory.
	 *
	 * @spec openspec/changes/archive/2026-12-05-object-archive-state/specs/object-lifecycle/spec.md
	 */
	public function getState(): ?string {
		return $this->state;
	}//end getState()

	/**
	 * Who put the object into the refusing state.
	 *
	 * @return string|null The user id, or null when the marker did not record one.
	 *
	 * @spec openspec/changes/archive/2026-12-05-object-archive-state/specs/object-lifecycle/spec.md
	 */
	public function getActor(): ?string {
		return $this->actor;
	}//end getActor()

	/**
	 * When the object entered the refusing state.
	 *
	 * @return string|null An ISO 8601 string, or null when the marker did not record one.
	 *
	 * @spec openspec/changes/archive/2026-12-05-object-archive-state/specs/object-lifecycle/spec.md
	 */
	public function getAt(): ?string {
		return $this->occurredAt;
	}//end getAt()

	/**
	 * Why the object entered the refusing state.
	 *
	 * @return string|null The reason from the marker, or null when it recorded none.
	 *
	 * @spec openspec/changes/archive/2026-12-05-object-archive-state/specs/object-lifecycle/spec.md#requirement-file-writes-honour-the-frozen-and-archived-marker-req-oas-007
	 */
	public function getReason(): ?string {
		return $this->reason;
	}//end getReason()

	/**
	 * The 409 body a file write answers with: the sentence and the marker.
	 *
	 * One shape for every door (the files API, the batch, a consumer that
	 * relays it), so a client reads `state`, `by`, `at` and `reason` the same
	 * way wherever the refusal came from.
	 *
	 * @return array{error: string, state: string|null, by: string|null, at: string|null, reason: string|null}
	 *
	 * @spec openspec/changes/archive/2026-12-05-object-archive-state/specs/object-lifecycle/spec.md#requirement-file-writes-honour-the-frozen-and-archived-marker-req-oas-007
	 */
	public function toResponseBody(): array {
		return [
			'error'  => $this->getMessage(),
			'state'  => $this->state,
			'by'     => $this->actor,
			'at'     => $this->occurredAt,
			'reason' => $this->reason,
		];
	}//end toResponseBody()

	/**
	 * The refusal for one state, carrying the marker's actor, time and reason.
	 *
	 * @param string            $state  The state word: `archived` or `frozen`.
	 * @param ObjectStateMarker $marker The stored marker.
	 *
	 * @return self The refusal.
	 */
	private static function refusal(string $state, ObjectStateMarker $marker): self {
		$message = $marker->archivedMessage();
		if ($state === 'frozen') {
			$message = $marker->frozenMessage();
		}

		if ($state === 'preserved') {
			$message = $marker->preservedMessage();
		}

		$exception = new self(message: $message);
		$exception->state = $state;
		$exception->actor = $marker->field(key: 'by');
		$exception->occurredAt = $marker->field(key: 'at');
		$exception->reason = $marker->field(key: 'reason');

		return $exception;
	}//end refusal()

	/**
	 * Constructor for ObjectStateWriteException.
	 *
	 * @param string $message The refusal message.
	 * @param int $code The error code (default: 409 Conflict).
	 * @param Throwable|null $previous The previous exception that caused this one.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-object-archive-state/specs/object-lifecycle/spec.md
	 */
	public function __construct(
		string $message = 'Cannot write to this object in its current state',
		int $code = 409,
		?Throwable $previous = null,
	) {
		parent::__construct(message: $message, code: $code, previous: $previous);
	}//end __construct()
}//end class
