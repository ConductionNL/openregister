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
	public const CLASS_RESTORE   = 'restore';
	public const CLASS_RELINK    = 'relink';
	public const CLASS_CHANGED   = 'changed';
	public const CLASS_GONE      = 'gone';
	public const CLASS_ALREADY   = 'already';
	public const CLASS_FORBIDDEN = 'forbidden';

	/**
	 * Every class an item can be in.
	 *
	 * @var list<string>
	 */
	public const CLASSES = [
		self::CLASS_RESTORE,
		self::CLASS_RELINK,
		self::CLASS_CHANGED,
		self::CLASS_GONE,
		self::CLASS_ALREADY,
		self::CLASS_FORBIDDEN,
	];

	/**
	 * The classes a restore leaves alone and names in its response.
	 *
	 * @var list<string>
	 */
	public const SKIPPED_CLASSES = [self::CLASS_CHANGED, self::CLASS_GONE, self::CLASS_ALREADY];

	/**
	 * The most audit rows one restore takes; a larger cascade is refused, never halved.
	 */
	public const MAX_ROWS = 5000;

	public const ACTION_CASCADE_DELETE = 'referential_integrity.cascade_delete';
	public const ACTION_SET_NULL       = 'referential_integrity.set_null';
	public const ACTION_SET_DEFAULT    = 'referential_integrity.set_default';

	/**
	 * How long before the root's own deletion a dependant's deletion may lie and
	 * still count as the same act: the cascade runs before the root is stamped,
	 * and a large cascade takes longer than a second.
	 */
	public const CASCADE_SPAN_SECONDS = 300;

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
	 * @param ObjectEntity           $root    The soft-deleted object; the caller has checked `update` on it.
	 * @param bool                   $cascade False restores the object alone, as before this change.
	 * @param DateTimeImmutable|null $now     The moment the recovery window is judged at; null is now.
	 *
	 * @return CascadeRestoreResult The dependants brought back and the references put back.
	 *
	 * @throws CascadeRestoreRefusedException 403 when one object may not be restored, 409 over the cap.
	 * @throws \Throwable When a write fails; nothing is kept.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function restore(ObjectEntity $root, bool $cascade, ?DateTimeImmutable $now=null): CascadeRestoreResult {
		if ($cascade === false) {
			return $this->writer->restoreRoot(root: $root);
		}

		return $this->restorePlan(root: $root, plan: $this->preview(root: $root, now: $now));
	}//end restore()

	/**
	 * Restore the object and the dependants of a plan already read, as one act.
	 *
	 * @param ObjectEntity       $root The soft-deleted object; the caller has checked `update` on it.
	 * @param CascadeRestorePlan $plan The plan {@see self::preview()} read for it.
	 *
	 * @return CascadeRestoreResult The dependants brought back and the references put back.
	 *
	 * @throws CascadeRestoreRefusedException 403 when one object may not be restored.
	 * @throws \Throwable When a write fails; nothing is kept.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	private function restorePlan(ObjectEntity $root, CascadeRestorePlan $plan): CascadeRestoreResult {
		if ($plan->isForbidden() === true) {
			throw CascadeRestoreRefusedException::forbidden(plan: $plan);
		}

		return $this->writer->restoreAll(root: $root, plan: $plan);
	}//end restorePlan()
}//end class
