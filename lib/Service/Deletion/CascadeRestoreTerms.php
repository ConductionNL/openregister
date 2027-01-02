<?php

/**
 * The words a cascade restore speaks: the classes an item can be in and the audit actions it reads.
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

/**
 * Constants shared by the parts of a cascade restore.
 *
 * They sit here, not on {@see CascadeRestoreService}, so the reader, classifier, writer and
 * plan name a constants class and the service is named only by what composes it.
 */
final class CascadeRestoreTerms {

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
}//end class
