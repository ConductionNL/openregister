<?php

/**
 * TimelineVisibilityServiceInterface: the public surface of TimelineVisibilityService, for callers to type against.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Notifications
 * @package  OCA\OpenRegister\Notifications\Service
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

namespace OCA\OpenRegister\Notifications\Service;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft;

/**
 * Every public method of TimelineVisibilityService. Callers depend on this interface, not on the class.
 */
interface TimelineVisibilityServiceInterface {

	/**
	 * The default: an entry nobody flagged stays behind the counter.
	 *
	 * @var string
	 */
	public const INTERNAL = 'internal';

	/**
	 * The flag that lets an entry reach a citizen; the Kernel note draft owns the value.
	 *
	 * @var string
	 */
	public const PUBLIC_ENTRY = NoteDraft::PUBLIC_VISIBILITY;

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
	public function normalise(?string $value): string;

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
	public function mayManage(?ObjectEntity $object): bool;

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
	public function effectiveFilter(?ObjectEntity $object, ?string $requested): ?string;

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
	public function filterRows(array $rows, ?string $filter): array;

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
	public function isTimelineIntegration(string $integrationId): bool;

	/**
	 * Whether a raw value names a valid flag at all.
	 *
	 * @param string|null $value The raw value from a payload.
	 *
	 * @return boolean True when the value is `internal` or `public`.
	 *
	 * @spec openspec/changes/timeline-entry-visibility/specs/object-interactions/spec.md
	 */
	public function isKnownValue(?string $value): bool;

	/**
	 * Whether the caller manages this object, the right to rewrite what a note says.
	 *
	 * @param ObjectEntity|null $object The object the note hangs on.
	 *
	 * @return boolean True when the caller holds `manage` on the object.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function mayManageObject(?ObjectEntity $object): bool;

	/**
	 * Record a note's move across the counter on the object's audit trail.
	 *
	 * @param ObjectEntity       $object The object the note hangs on.
	 * @param NoteVisibilityMove $move   The note and its values before and after.
	 *
	 * @return boolean True when an audit entry was written.
	 *
	 * @spec openspec/changes/timeline-entry-visibility/specs/object-interactions/spec.md
	 */
	public function auditNoteMove(ObjectEntity $object, NoteVisibilityMove $move): bool;

	/**
	 * Record another timeline event (e.g. an entry's withdrawal) on the object's audit trail.
	 *
	 * @param ObjectEntity         $object  The object the entry hangs on.
	 * @param string               $action  The audit action.
	 * @param array<string, mixed> $context The audit context.
	 *
	 * @return boolean True when an audit entry was written.
	 *
	 * @spec openspec/changes/archive/2026-12-05-object-archive-state/specs/object-lifecycle/spec.md#requirement-a-record-closes-to-new-entries-and-an-entry-can-be-withdrawn-or-locked-req-oas-006
	 */
	public function auditTimelineEvent(ObjectEntity $object, string $action, array $context): bool;
}//end interface
