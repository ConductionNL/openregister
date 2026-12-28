<?php

/**
 * OpenRegister sharer access sweep sources
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob\Support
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

namespace OCA\OpenRegister\BackgroundJob\Support;

use OCA\OpenRegister\Service\Rbac\SharerFolderAccess;

/**
 * What a sharer access sweep needs: the sharer folder access it revokes through and the view of the
 * folders and objects it walks.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
final class SharerAccessSweepSources {
	/**
	 * Bundle the services.
	 *
	 * @param SharerFolderAccess     $sharerAccess Grants and revokes a sharer's folder access.
	 * @param SharerViewSource       $source       The managed folders and the objects behind them.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function __construct(
		public readonly SharerFolderAccess $sharerAccess,
		public readonly SharerViewSource $source,
	) {
	}//end __construct()
}//end class
