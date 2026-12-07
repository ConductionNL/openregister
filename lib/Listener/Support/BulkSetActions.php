<?php

/**
 * OpenRegister BulkSetActions
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener\Support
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

namespace OCA\OpenRegister\Listener\Support;

use OCA\OpenRegister\BulkAction\RestorePriorValuesActionInterface;
use OCA\OpenRegister\BulkAction\RunActionActionInterface;
use OCA\OpenRegister\BulkAction\SelectionExportActionInterface;
use OCA\OpenRegister\Kernel\Contracts\Processes\WholeSetExportActionInterface;

/**
 * The built-in bulk actions that work on the selection as a set: extract, restore, run.
 *
 * @spec openspec/specs/bulk-action-jobs/spec.md
 */
final class BulkSetActions {
	/**
	 * Bundle the actions.
	 *
	 * @param WholeSetExportActionInterface     $exportWholeSet The whole-set extract.
	 * @param RestorePriorValuesActionInterface $restore        The inverse of a reversible job.
	 * @param RunActionActionInterface          $runAction      A declared object action on a large selection.
	 * @param SelectionExportActionInterface|null $exportSelection The Tables page's export of a selection or a filtered set.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	public function __construct(
		public readonly WholeSetExportActionInterface $exportWholeSet,
		public readonly RestorePriorValuesActionInterface $restore,
		public readonly RunActionActionInterface $runAction,
		public readonly ?SelectionExportActionInterface $exportSelection=null,
	) {
	}//end __construct()
}//end class
