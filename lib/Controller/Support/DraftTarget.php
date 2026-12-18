<?php

/**
 * OpenRegister DraftTarget
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\DraftVersion;

/**
 * A draft the caller may see, with the object it belongs to.
 *
 * @spec openspec/changes/archive/2026-11-30-records-draft-versions
 */
final class DraftTarget {
	/**
	 * Name the draft of a versions action.
	 *
	 * @param DraftVersion   $draft  The draft.
	 * @param VersionsTarget $target The object, schema and caller the draft belongs to.
	 */
	public function __construct(
		public readonly DraftVersion $draft,
		public readonly VersionsTarget $target,
	) {
	}//end __construct()
}//end class
