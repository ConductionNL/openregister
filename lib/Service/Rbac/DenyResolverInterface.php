<?php

/**
 * The contract callers of DenyResolver type against.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

/**
 * The narrow contract of DenyResolver, bound in ContractBindings.
 *
 * Every method is described on DenyResolver.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

/**
 * The narrow contract of DenyResolver, bound in ContractBindings.
 *
 * Every method is described on DenyResolver.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 *
 * The keys stay here; the methods live in three role interfaces, so a caller that needs one role can depend on that role alone.
 */
interface DenyResolverInterface extends
	DenyBlockReaderInterface,
	DenyPrincipalsInterface,
	DenyDecisionsInterface {

	/**
	 * The authorization-block key carrying the denials.
	 *
	 * @var string
	 */
	public const DENY_KEY = 'deny';

	/**
	 * The pseudo-principal every caller carries, authenticated or not.
	 *
	 * @var string
	 */
	public const PRINCIPAL_PUBLIC = 'public';

	/**
	 * The pseudo-principal every signed-in caller carries.
	 *
	 * @var string
	 */
	public const PRINCIPAL_AUTHENTICATED = 'authenticated';

	/**
	 * The prefix that makes a deny entry name one user rather than a group.
	 *
	 * @var string
	 */
	public const USER_PREFIX = 'user:';
}//end interface
