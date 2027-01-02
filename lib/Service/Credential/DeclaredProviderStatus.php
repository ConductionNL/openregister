<?php

/**
 * DeclaredProviderStatus — the admission states of an app-declared provider.
 *
 * The names live here, apart from DeclaredProviderResolver, so that the code that
 * only compares or writes a state does not depend on the resolver that decides it.
 * The resolver keeps its `STATUS_*` constants as aliases of these.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/app-declared-credential-providers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Credential;

/**
 * The admission states a declared provider can be in.
 *
 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-a-novel-declaration-is-unusable-until-an-administrator-approves-it
 */
final class DeclaredProviderStatus {

	/**
	 * Usable: narrowing, or approved on the current digest.
	 *
	 * @var string
	 */
	public const ADMITTED = 'admitted';

	/**
	 * Waiting for an administrator decision on the current digest.
	 *
	 * @var string
	 */
	public const PENDING = 'pending';

	/**
	 * Rejected by an administrator on the current digest.
	 *
	 * @var string
	 */
	public const REJECTED = 'rejected';

	/**
	 * Revoked by an administrator on the current digest.
	 *
	 * @var string
	 */
	public const REVOKED = 'revoked';

	/**
	 * The declaring file failed validation.
	 *
	 * @var string
	 */
	public const INVALID = 'invalid';

	/**
	 * No enabled app declares the identifier.
	 *
	 * @var string
	 */
	public const UNKNOWN = 'unknown';

	/**
	 * Not instantiable: a holder of names only.
	 */
	private function __construct() {
	}//end __construct()
}//end class
