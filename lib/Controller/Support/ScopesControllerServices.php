<?php

/**
 * OpenRegister scopes controller services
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

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCP\IUserManager;

/**
 * The register and schema lookups the scopes endpoint lists from, and the user lookup its matrix preview uses.
 *
 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-misc/tasks.md#task-5
 */
final readonly class ScopesControllerServices {
	/**
	 * Bundle the services.
	 *
	 * @param RegisterMapperInterface $registerMapper Register lookup.
	 * @param SchemaMapperInterface   $schemaMapper   Schema lookup.
	 * @param IUserManager|null       $userManager    Finds the user a matrix preview is for.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-misc/tasks.md#task-5
	 */
	public function __construct(
		public RegisterMapperInterface $registerMapper,
		public SchemaMapperInterface $schemaMapper,
		public ?IUserManager $userManager = null,
	) {
	}//end __construct()

	/**
	 * The report over these lookups and an RBAC evaluator.
	 *
	 * @param PermissionHandlerInterface $permissionHandler RBAC evaluator that owns the rule chain.
	 *
	 * @return ScopeReport The report.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-misc/tasks.md#task-5
	 */
	public function scopeReport(PermissionHandlerInterface $permissionHandler): ScopeReport {
		return new ScopeReport(
			catalogue: new ScopeCatalogue(registerMapper: $this->registerMapper, schemaMapper: $this->schemaMapper),
			actions: new ScopeActions(permissionHandler: $permissionHandler)
		);
	}//end scopeReport()
}//end class
