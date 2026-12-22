<?php

/**
 * OpenRegister ObjectExistsException
 *
 * This file contains the exception class for insert-only save conflicts.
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

namespace OCA\OpenRegister\Exception;

use Exception;
use Throwable;

/**
 * Exception thrown when an insert-only save finds the object already present
 *
 * `saveObject()` is an upsert by default: given a uuid that already exists it
 * updates, silently and successfully. That is the right behaviour for most
 * callers and is unchanged.
 *
 * It is the wrong behaviour for a caller that is claiming something — a lock, a
 * slot, a lease, a ticket number, a queue position. There, "it already existed"
 * is the whole answer, and losing it means two callers both believe they won.
 * Such a caller passes `$failIfExists: true` and receives this exception
 * instead of a silent overwrite.
 *
 * Uses HTTP 409 Conflict: the request could not be completed because of a
 * conflict with the current state of the resource (RFC 9110 §15.5.10).
 *
 * This IS safe under concurrency as of openregister#2215. An earlier version of
 * this note said the opposite, and it was true when written: the only guard
 * then sat between the existence lookup and the write, so several simultaneous
 * callers could all pass it and all receive 201. The arbitration now lives in
 * MagicMapper, which refuses both the update branch and a losing INSERT when
 * insert-only is asked for. Verified 6/6 races at 12 concurrent claimants on
 * one identifier: 1x201, 11x409, one row.
 *
 * The mechanism is worth knowing before changing that code: the losing writer
 * usually never reaches an INSERT at all. It passes the service-level lookup,
 * so the audit trail records `create`, and then the mapper's own lookup finds
 * the winner's row and takes the UPDATE branch. Guarding only the constraint
 * violation therefore fixes almost nothing.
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
 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-create-that-finds-its-identifier-taken-runs-the-update-guard
 */
class ObjectExistsException extends Exception {

	/**
	 * Whether the identifier is held by a soft-deleted object; set only by asHeldByDeletedObject().
	 *
	 * @var bool
	 */
	private bool $deleted = false;

	/**
	 * Constructor for ObjectExistsException
	 *
	 * HTTP 409 Conflict by default: the caller asked to create, and creating
	 * would have overwritten something that was already there.
	 *
	 * @param string         $message  The error message describing the conflict
	 * @param string|null    $uuid     The identifier that already existed
	 * @param int            $code     The error code (default: 409 Conflict)
	 * @param Throwable|null $previous The previous exception that caused this one
	 *
	 * @return void
	 */
	public function __construct(
		string $message='An object with this identifier already exists',
		private readonly ?string $uuid=null,
		int $code=409,
		?Throwable $previous=null,
	) {
		parent::__construct(message: $message, code: $code, previous: $previous);
	}//end __construct()

	/**
	 * Get the identifier of the object that already existed.
	 *
	 * Lets a caller distinguish "my claim lost" from "something else went
	 * wrong" without parsing the message.
	 *
	 * @return string|null The conflicting identifier, when known.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-create-that-finds-its-identifier-taken-runs-the-update-guard
	 */
	public function getUuid(): ?string {
		return $this->uuid;
	}//end getUuid()

	/**
	 * The refusal of a claim on an identifier that a soft-deleted object still holds.
	 *
	 * A tombstone keeps its uuid so the object can be restored, so every read
	 * reports the object absent while a claim on its identifier is refused. The
	 * message says so and names the two ways to free it (openregister#2492).
	 *
	 * @param string $uuid The identifier the deleted object holds.
	 *
	 * @return self
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-create-that-finds-its-identifier-taken-runs-the-update-guard
	 */
	public static function heldByDeletedObject(string $uuid): self {
		return (new self(uuid: $uuid))->asHeldByDeletedObject();
	}//end heldByDeletedObject()

	/**
	 * This refusal, reworded for an identifier that a soft-deleted object still holds.
	 *
	 * The message names the two ways to free the identifier (openregister#2492).
	 *
	 * @return self This refusal.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-create-that-finds-its-identifier-taken-runs-the-update-guard
	 */
	public function asHeldByDeletedObject(): self {
		$this->message = sprintf(
			'The identifier "%s" is held by a deleted object. Restore it, or destroy it from the trash to free the identifier; '
			.'a claim that must be taken again is deleted with permanent: true.',
			(string)$this->uuid
		);
		$this->deleted = true;

		return $this;
	}//end asHeldByDeletedObject()

	/**
	 * Whether the identifier is held by a soft-deleted object rather than a live one.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-create-that-finds-its-identifier-taken-runs-the-update-guard
	 */
	public function isHeldByDeletedObject(): bool {
		return $this->deleted;
	}//end isHeldByDeletedObject()
}//end class
