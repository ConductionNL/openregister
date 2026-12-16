<?php

/**
 * Keys of an authorization block that shape who it admits, rather than naming a verb.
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

use OCA\OpenRegister\Kernel\Contracts\DenyResolverInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectScopeResolverInterface;

/**
 * The first half of PermissionCatalogueInterface::CONTROL_KEYS.
 *
 * A key in a block that is not a control key is read as a VERB, so every key listed here was once
 * refused at schema save as an "unknown verb" before it was added.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
interface BlockControlKeysInterface {

	/**
	 * Settings of a block that decide whom it admits.
	 *
	 * @var array<int, string>
	 */
	public const BLOCK_CONTROL_KEYS = [
		'roles',
		'public',
		'inheritFromPublic',
		ObjectScopeResolverInterface::SCOPE_KEY,
		DenyResolverInterface::DENY_KEY,
		// THE MATRIX IS A DECLARATION, NOT A VERB (`rbac-department-role-matrix`): read as a verb,
		// assertGrantable() refused every schema save carrying one with "unknown verb: matrix".
		DepartmentMatrixCompiler::KEY,
		// The effective token grant a request carries, written into the block by TokenGrantNarrower;
		// read as a verb every narrowed schema was refused with "unknown verb: x-openregister-token-grant".
		TokenGrantNarrower::MARKER,
	];
}//end interface
