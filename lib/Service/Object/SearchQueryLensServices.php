<?php

/**
 * OpenRegister search query lens services
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Kernel\Contracts\Core\ReadHistoryInterface;
use OCP\IUserSession;

/**
 * What scopes a search to a view and to the caller's own lenses.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final class SearchQueryLensServices {
	/**
	 * Bundle the services.
	 *
	 * @param ViewScopeApplier          $viewScope   Merges a view's stored query into a search.
	 * @param IUserSession|null         $userSession Resolves the caller for the lenses and `me`.
	 * @param ReadHistoryInterface|null $readHistory The read history behind the `_recent` lens; absent, the lens
	 *                                               answers an empty page, never the whole register.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function __construct(
		public readonly ViewScopeApplier $viewScope,
		public readonly ?IUserSession $userSession = null,
		public readonly ?ReadHistoryInterface $readHistory = null,
	) {
	}//end __construct()
}//end class
