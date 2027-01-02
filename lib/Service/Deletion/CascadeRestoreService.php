<?php

/**
 * Restore a deleted object together with what its delete cascaded to.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Deletion
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Deletion;

use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;

/**
 * Reads back what a delete wrote down and undoes it, without overwriting later work.
 *
 * A delete leaves one audit entry per object it acted on, keyed by the
 * deleted object in the indexed `trigger_object` column: a
 * `referential_integrity.cascade_delete` for every dependant it soft-deleted,
 * and a `set_null` or `set_default` for every surviving object whose
 * reference it cleared. {@see self::preview()} classifies each of those
 * objects as it is now; {@see self::restore()} runs the restores and relinks
 * in one transaction, and refuses the whole act when the caller may not write
 * one of them.
 *
 * Reading the evidence, classifying and writing live in
 * {@see CascadeEvidenceReader}, {@see CascadeRestoreClassifier} and
 * {@see CascadeRestoreWriter}; this class composes them.
 *
 * Two classes protect other people's work: an object deleted again later, or
 * restored since, is `already`; a reference someone has set to another value
 * since is `changed`. Neither is touched.
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */
class CascadeRestoreService {
	/**
	 * The constants below moved to {@see CascadeRestoreTerms}; they stay here as aliases for callers outside this folder.
	 */
	public const CLASS_RESTORE   = CascadeRestoreTerms::CLASS_RESTORE;
	public const CLASS_RELINK    = CascadeRestoreTerms::CLASS_RELINK;
	public const CLASS_CHANGED   = CascadeRestoreTerms::CLASS_CHANGED;
	public const CLASS_GONE      = CascadeRestoreTerms::CLASS_GONE;
	public const CLASS_ALREADY   = CascadeRestoreTerms::CLASS_ALREADY;
	public const CLASS_FORBIDDEN = CascadeRestoreTerms::CLASS_FORBIDDEN;

	/**
	 * Every class an item can be in.
	 *
	 * @var list<string>
	 */
	public const CLASSES = CascadeRestoreTerms::CLASSES;

	/**
	 * The classes a restore leaves alone and names in its response.
	 *
	 * @var list<string>
	 */
	public const SKIPPED_CLASSES = CascadeRestoreTerms::SKIPPED_CLASSES;

	public const MAX_ROWS = CascadeRestoreTerms::MAX_ROWS;

	public const ACTION_CASCADE_DELETE = CascadeRestoreTerms::ACTION_CASCADE_DELETE;
	public const ACTION_SET_NULL       = CascadeRestoreTerms::ACTION_SET_NULL;
	public const ACTION_SET_DEFAULT    = CascadeRestoreTerms::ACTION_SET_DEFAULT;

	public const CASCADE_SPAN_SECONDS = CascadeRestoreTerms::CASCADE_SPAN_SECONDS;

	/**
	 * Reads the audit rows and the objects they name.
	 *
	 * @var CascadeEvidenceReader
	 */
	private readonly CascadeEvidenceReader $evidence;

	/**
	 * Classifies each row against the object as it is now.
	 *
	 * @var CascadeRestoreClassifier
	 */
	private readonly CascadeRestoreClassifier $classifier;

	/**
	 * Writes the restore in one transaction.
	 *
	 * @var CascadeRestoreWriter
	 */
	private readonly CascadeRestoreWriter $writer;

	/**
	 * Constructor.
	 *
	 * @param CascadeRestoreStore      $store      The trail the delete wrote to, the object store, the patch
	 *                                             path a relink writes through and the transaction.
	 * @param CascadeRestoreClassifier $classifier Judges each object against the caller's rights and its window.
	 */
	public function __construct(
		CascadeRestoreStore $store,
		CascadeRestoreClassifier $classifier,
	) {
		$this->evidence   = new CascadeEvidenceReader(store: $store);
		$this->classifier = $classifier;
		$this->writer     = new CascadeRestoreWriter(store: $store);
	}//end __construct()

	/**
	 * What restoring this object with its cascade would do, written by nothing.
	 *
	 * @param ObjectEntity           $root The soft-deleted object.
	 * @param DateTimeImmutable|null $now  The moment windows are judged at (now when null).
	 *
	 * @return CascadeRestorePlan Every object the delete acted on, classified.
	 *
	 * @throws CascadeRestoreRefusedException 409 when the cascade is over {@see self::MAX_ROWS}.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function preview(ObjectEntity $root, ?DateTimeImmutable $now=null): CascadeRestorePlan {
		$rootUuid = (string)$root->getUuid();
		$rows     = $this->evidence->rows(rootUuid: $rootUuid);
		$context  = new CascadeRestoreContext(
			root: $root,
			now: ($now ?? new DateTimeImmutable()),
			found: $this->evidence->found(rows: $rows, rootUuid: $rootUuid)
		);
		$items    = [];
		foreach ($this->evidence->distinct(rows: $rows, rootUuid: $rootUuid) as $row) {
			$items[] = $this->classifier->classify(row: $row, context: $context);
		}

		return new CascadeRestorePlan(root: $rootUuid, cascadeKnown: $rows !== [], items: $items);
	}//end preview()

	/**
	 * Restore the object and, unless told not to, what its delete cascaded to, as one act.
	 *
	 * Every restore and relink runs in one transaction: a failure in any of
	 * them rolls back the root as well, so nobody is left with half a tree.
	 *
	 * @param ObjectEntity $root    The soft-deleted object; the caller has checked `update` on it.
	 * @param bool         $cascade False restores the object alone, as before this change.
	 *
	 * @return CascadeRestoreResult The dependants brought back and the references put back.
	 *
	 * @throws CascadeRestoreRefusedException 403 when one object may not be restored, 409 over the cap.
	 * @throws \Throwable When a write fails; nothing is kept.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function restore(ObjectEntity $root, bool $cascade): CascadeRestoreResult {
		if ($cascade === false) {
			return $this->writer->restoreRoot(root: $root);
		}

		$plan = $this->preview(root: $root);
		if ($plan->isForbidden() === true) {
			throw CascadeRestoreRefusedException::forbidden(plan: $plan);
		}

		return $this->writer->restoreAll(root: $root, plan: $plan);
	}//end restore()
}//end class
