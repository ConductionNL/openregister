<?php

/**
 * SharePrincipalDeriverInterface: what callers outside the component use of SharePrincipalDeriver.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sharing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/shared-credentials-and-flows/specs/credential-sharing/spec.md#requirement-a-brokered-credential-carries-a-principal-share-list
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sharing;

use OCA\OpenRegister\Kernel\Contracts\Core\SharePrincipalsInterface;

/**
 * Validates an object's share list and derives the principal lists RBAC matches.
 *
 * Declares only what callers outside the component use; the rest of the
 * class stays its own. The methods live on the Kernel port it extends.
 */
interface SharePrincipalDeriverInterface extends SharePrincipalsInterface {

	/**
	 * The rich share list property.
	 *
	 * @var string
	 */
	public const PROP_SHARED_WITH = 'sharedWith';

	/**
	 * The derived user-principal list property.
	 *
	 * @var string
	 */
	public const PROP_SHARED_USERS = 'sharedUsers';

	/**
	 * The derived group-principal list property.
	 *
	 * @var string
	 */
	public const PROP_SHARED_GROUPS = 'sharedGroups';
}//end interface
