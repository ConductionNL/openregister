<?php

/**
 * The contract callers of ObjectScopeResolver type against.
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
 * The narrow contract of ObjectScopeResolver, bound in ContractBindings.
 *
 * Every method is described on ObjectScopeResolver.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

/**
 * The narrow contract of ObjectScopeResolver, bound in ContractBindings.
 *
 * Every method is described on ObjectScopeResolver.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 *
 * The keys stay here; the methods live in three role interfaces, so a caller that needs one role can depend on that role alone.
 */
interface ObjectScopeResolverInterface extends
	ObjectScopeReaderInterface,
	ObjectScopeAdmissionInterface,
	ObjectScopeSqlInterface {

	/**
	 * The authorization-block key carrying the scope.
	 *
	 * @var string
	 */
	public const SCOPE_KEY = 'scope';

	/**
	 * The default scope: the object answers to the schema's rules.
	 *
	 * @var string
	 */
	public const SCOPE_ORGANISATION = 'organisation';

	/**
	 * The private scope: owner, administrators and invited principals only.
	 *
	 * @var string
	 */
	public const SCOPE_PRIVATE = 'private';

	/**
	 * The authorization-block key carrying the OWNING GROUP.
	 *
	 * A second owner, which is a group rather than a person. It is stored beside
	 * `scope` in the same block, for the reason `scope` is stored there: the
	 * object's `_authorization` column already is the per-object access record,
	 * and a new column would need a migration on every magic table to say
	 * something the block can already carry.
	 *
	 * It admits on exactly the terms the named owner does, which is what makes a
	 * colleague able to edit the record without being handed it first. It is NOT
	 * a grant: a grant re-opens a private object within the schema's ceiling,
	 * while the owning group IS an owner and so is admitted unconditionally.
	 *
	 * @var string
	 */
	public const OWNER_GROUP_KEY = 'ownerGroup';
}//end interface
