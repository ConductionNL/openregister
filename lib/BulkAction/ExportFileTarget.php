<?php

/**
 * ExportFileTarget: whose Exports folder an export row goes to, and with which profile.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category  BulkAction
 * @package   OCA\OpenRegister\BulkAction
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BulkAction;

use OCA\OpenRegister\Db\ExportProfile;
use OCP\IUser;

/**
 * The actor a selection export runs as and the profile that names its file.
 *
 * @spec openspec/changes/archive/2026-12-05-tables-bulk-jobs-and-file-search/specs/bulk-action-jobs/spec.md#requirement-the-tables-page-runs-bulk-actions-as-jobs
 */
final class ExportFileTarget {
	/**
	 * Name the target.
	 *
	 * @param IUser         $actor   The user the job runs as.
	 * @param ExportProfile $profile The unsaved profile; its name is the file name without extension.
	 *
	 * @spec openspec/changes/archive/2026-12-05-tables-bulk-jobs-and-file-search/specs/bulk-action-jobs/spec.md#requirement-the-tables-page-runs-bulk-actions-as-jobs
	 */
	public function __construct(
		public readonly IUser $actor,
		public readonly ExportProfile $profile,
	) {
	}//end __construct()

	/**
	 * The job's file name, with its extension.
	 *
	 * @return string The file name.
	 *
	 * @spec openspec/changes/archive/2026-12-05-tables-bulk-jobs-and-file-search/specs/bulk-action-jobs/spec.md#requirement-the-tables-page-runs-bulk-actions-as-jobs
	 */
	public function fileName(): string {
		return $this->profile->getName() . '.csv';
	}//end fileName()
}//end class
