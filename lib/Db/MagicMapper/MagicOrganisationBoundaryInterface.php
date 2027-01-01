<?php

/**
 * MagicOrganisationBoundaryInterface: Decides how the organisation boundary applies to a schema or a row.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;

/**
 * Decides how the organisation boundary applies to a schema or a row.
 *
 * One role of MagicAccessPredicateInterface: a caller that needs only this role types against it.
 */
interface MagicOrganisationBoundaryInterface {
	/**
	 * Whether a `public` read rule lifts the organisation filter for the current caller.
	 *
	 * @param Schema $schema The schema being read.
	 *
	 * @return bool True when the `public` rule may lift the organisation filter.
	 *
	 * @see MagicRbacHandler::publicReadLiftsOrganisationFilter()
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-when-inheritfrompublic-is-false-authenticated-users-must-not-qualify-for-public-rules
	 */
	public function publicReadLiftsOrganisationFilter(Schema $schema): bool;

	/**
	 * Whether a default read's organisation boundary carries a branch for the
	 * caller's conditional `crossOrganisation` rules.
	 *
	 * @param Schema $schema The schema being read.
	 *
	 * @return bool True when it does.
	 *
	 * @see MagicSearchHandler::organisationBoundaryHasCrossOrganisationBranch()
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-multi-tenancy-integration-with-scopes
	 */
	public function organisationBoundaryHasCrossOrganisationBranch(Schema $schema): bool;

	/**
	 * The rows the caller's conditional `crossOrganisation` rules admit, as the SQL the list ORs into its
	 * organisation boundary.
	 *
	 * @param Schema $schema The schema being read.
	 *
	 * @return string|null The branch predicate, or null when no rule renders.
	 *
	 * @see MagicSearchHandler::organisationBoundaryCrossOrganisationBranchSql()
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-multi-tenancy-integration-with-scopes
	 */
	public function organisationBoundaryCrossOrganisationBranchSql(Schema $schema): ?string;

	/**
	 * Whether a default list read waives the organisation boundary for this
	 * caller because RBAC governs the rows instead.
	 *
	 * @param Schema $schema The schema being read.
	 *
	 * @return bool True when the list would not apply the organisation filter.
	 *
	 * @see MagicSearchHandler::organisationBoundaryWaivedByRbac()
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function organisationBoundaryWaivedByRbac(Schema $schema): bool;

	/**
	 * Whether a default list read widens the organisation boundary by the
	 * rows with no organisation, because the caller's grant comes from the
	 * register cascade.
	 *
	 * @param Schema $schema The schema being read.
	 *
	 * @return bool True when the list's organisation filter also admits org-less rows.
	 *
	 * @see MagicSearchHandler::organisationlessRowsAdmittedByRbac()
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-register-level-authorization-cascade
	 */
	public function organisationlessRowsAdmittedByRbac(Schema $schema): bool;

	/**
	 * Whether a stored row lies inside the caller's organisations.
	 *
	 * Decided on the row's own organisation through the caller's own
	 * organisation scope, without the read rules: a `public` read rule that
	 * lifts the organisation filter for reading does not widen this answer,
	 * and neither does the Default Organisation's shipped configuration that
	 * the read filter admits. The row's register and schema name the table,
	 * for shared master data.
	 *
	 * @param ObjectEntity $row The stored row.
	 *
	 * @return bool True when the caller's organisation scope holds the row.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function callerOrganisationsHold(ObjectEntity $row): bool;

	/**
	 * Whether the caller reads a stored row only because it is the Default Organisation's shipped configuration.
	 *
	 * @param ObjectEntity $row The stored row.
	 *
	 * @return bool True for a Default Organisation row outside the caller's own organisations.
	 *
	 * @spec openspec/specs/organisation-tenancy-scope/spec.md#requirement-req-ots-004-reads-admit-the-default-organisations-shipped-configuration
	 */
	public function readsOnlyAsShippedConfiguration(ObjectEntity $row): bool;
}//end interface
