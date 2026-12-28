<?php

/**
 * ScanAccessResolver: the caller's organisation scope and row rule for one scanned table.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

/**
 * Decides the caller's access to one scanned register and schema, as the list path would.
 *
 * MagicOrganizationHandler decides the organisation scope; the register+schema
 * pair goes with the question because a shared master-data declaration
 * (REQ-SLE-001) widens the readable set for exactly that pair. Like the list
 * (MagicSearchHandler::multitenancyApplies()), the boundary is waived when the
 * caller reaches the rows through an RBAC rule, and widened by the org-less rows
 * for a grant from the register cascade; both only together with the row rule.
 * Moved out of AggregationRunner so the query plan executor decides the same way.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */
final class ScanAccessResolver {

	/**
	 * An organisation scope SQL cannot render: the boundary has a branch for the
	 * caller's conditional `crossOrganisation` rules and none of them compiles. ScanRules refuses it.
	 */
	public const SCOPE_CROSS_ORGANISATION_BRANCH = 'cross-organisation-branch';

	/**
	 * Build the resolver.
	 *
	 * @param MagicAccessPredicateInterface      $tables The engine's boundary questions and row rule
	 * @param OrganisationScopeResolverInterface $scopes The organisation scope of the list path
	 */
	public function __construct(
		private readonly MagicAccessPredicateInterface $tables,
		private readonly OrganisationScopeResolverInterface $scopes,
	) {
	}//end __construct()

	/**
	 * The caller's access to a register and schema.
	 *
	 * @param ScanSource $source  The register and schema
	 * @param bool       $rowRbac Whether the caller's row-level read rule applies
	 *
	 * @return ScanAccess
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
	 */
	public function access(ScanSource $source, bool $rowRbac): ScanAccess {
		$scope = $this->scopes->resolveOrganizationScope(
			registerId: $source->register->getId(),
			schemaId: $source->schema->getId()
		);
		if ($rowRbac === false) {
			return new ScanAccess(organisationScope: $scope);
		}

		return $this->underRowRule(source: $source, scope: $scope);
	}//end access()

	/**
	 * The access once the caller's row rule applies.
	 *
	 * A schema whose boundary has a cross-organisation branch keeps the list's scope (with the org-less
	 * rows a register-cascade grant admits) and carries the branch beside it, as the list ORs it into the
	 * organisation condition. A branch that does not render leaves the scope SQL cannot express, which
	 * ScanRules refuses.
	 *
	 * @param ScanSource                                     $source The register and schema
	 * @param array{mode: string, uuids: array<int, string>} $scope  The list path's scope
	 *
	 * @return ScanAccess
	 */
	private function underRowRule(ScanSource $source, array $scope): ScanAccess {
		$rule = $this->tables->rbacRowPredicateSql(schema: $source->schema, register: $source->register);
		if ($this->tables->organisationBoundaryHasCrossOrganisationBranch(schema: $source->schema) === false) {
			return new ScanAccess(organisationScope: $this->plainScope(source: $source, scope: $scope), rowPredicate: $rule);
		}

		$branch = $this->tables->organisationBoundaryCrossOrganisationBranchSql(schema: $source->schema);
		if ($branch === null) {
			$refused = ['mode' => self::SCOPE_CROSS_ORGANISATION_BRANCH, 'uuids' => []];

			return new ScanAccess(organisationScope: $refused, rowPredicate: $rule);
		}

		return new ScanAccess(
			organisationScope: $this->plainScope(source: $source, scope: $scope),
			rowPredicate: $rule,
			organisationBranch: $branch
		);
	}//end underRowRule()

	/**
	 * The organisation scope of a schema with no cross-organisation branch, once the row rule applies.
	 *
	 * @param ScanSource                                     $source The register and schema
	 * @param array{mode: string, uuids: array<int, string>} $scope  The list path's scope
	 *
	 * @return array{mode: string, uuids: array<int, string>}
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) admitOrganisationless is a pure scope transformation
	 */
	private function plainScope(ScanSource $source, array $scope): array {
		if ($this->tables->organisationBoundaryWaivedByRbac(schema: $source->schema) === true) {
			return ['mode' => OrganisationScopeResolverInterface::SCOPE_ALL, 'uuids' => []];
		}

		if ($this->tables->organisationlessRowsAdmittedByRbac(schema: $source->schema) === true) {
			return OrganisationlessAdmission::admit(scope: $scope);
		}

		return $scope;
	}//end plainScope()
}//end class
