<?php

/**
 * OpenRegister PersonalTokenGrantsController: who is calling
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
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/auth-system/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\Rbac\PersonalTokenGrantBinder;
use OCA\OpenRegister\Service\Rbac\TokenGrantSource;
use OCP\Authentication\Token\IProvider as ITokenProvider;

/**
 * Tells a token caller from an interactive one, and resolves the app password the editor is given.
 *
 * @spec openspec/specs/auth-system/spec.md
 */
final class PersonalTokenGrantCallers {
	/**
	 * Bundle the services.
	 *
	 * @param PersonalTokenGrantBinder $binder        Tells a token request from an interactive one.
	 * @param TokenGrantSource         $source        The grant a Consumer bound for this request.
	 * @param ITokenProvider|null      $tokenProvider Resolves an app password its owner pastes into the editor.
	 */
	public function __construct(
		public readonly PersonalTokenGrantBinder $binder,
		public readonly TokenGrantSource $source,
		public readonly ?ITokenProvider $tokenProvider = null,
	) {
	}//end __construct()
}//end class
