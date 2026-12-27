<?php

/**
 * OrganisationBoundaryRules: Decides when the organisation boundary applies to a magic table read.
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

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\OrganisationContext;

/**
 * Decides when the organisation boundary applies to a magic table read.
 *
 * MagicSearchHandler builds its organisation filter from these decisions, and
 * MagicMapper and the aggregation runner ask the same questions of a schema,
 * so the SQL and the callers that reason about it never disagree.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
class OrganisationBoundaryRules {

	/**
	 * Whether the current read goes past an active organisation context (see outsideOrganisationContext()).
	 *
	 * @var bool
	 */
	private bool $outsideOrgContext = false;

	/**
	 * Constructor.
	 *
	 * @param MagicSearchAccess $access The search handler's access collaborators; its RBAC handler answers the rule questions.
	 */
	public function __construct(
		private readonly MagicSearchAccess $access,
	) {
	}//end __construct()

	/**
	 * Run a read that goes past an active organisation context, and restore the context afterwards.
	 *
	 * @param \Closure $read The read.
	 *
	 * @return mixed What the read returns.
	 *
	 * @spec openspec/specs/object-validation/spec.md
	 */
	public function outsideOrganisationContext(\Closure $read): mixed {
		$this->outsideOrgContext = true;
		try {
			return $read();
		} finally {
			$this->outsideOrgContext = false;
		}
	}//end outsideOrganisationContext()

	/**
	 * Whether an active organisation context bounds this read.
	 *
	 * @return bool True inside an organisation context, unless countOrganisationless() is running.
	 */
	private function organisationContextBounds(): bool {
		return $this->outsideOrgContext === false && (new OrganisationContext())->isActive() === true;
	}//end organisationContextBounds()

	/**
	 * Decide whether the organisation boundary applies to this read.
	 *
	 * Extracted from {@see applyAccessControlFilters()} so the QueryBuilder
	 * path and the string-SQL path (UNION search, UNION facets) take ONE
	 * decision and only render it differently. The two disagreeing is exactly
	 * how the union path came to return another organisation's rows: the RBAC
	 * half was carried across and this half was not, and nothing compared them.
	 *
	 * @param Schema      $schema  The schema being read.
	 * @param ReadPosture $posture RBAC on or off, the multitenancy flag ALREADY resolved
	 *                             against the schema, and whether the caller asked for it explicitly.
	 *
	 * @return bool True when the organisation filter must be emitted.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function multitenancyApplies(Schema $schema, ReadPosture $posture): bool {
		// Code acting for an organisation always reads inside it.
		if ($this->organisationContextBounds() === true) {
			return true;
		}

		if ($posture->multitenancy === false) {
			return false;
		}

		// Without RBAC no rule can waive the boundary: apply multitenancy as normal.
		return $posture->rbac === false
			|| $this->rbacKeepsOrganisationBoundary(schema: $schema, multitenancyExplicit: $posture->multitenancyExplicit);
	}//end multitenancyApplies()

	/**
	 * Whether the organisation boundary still applies once RBAC is on.
	 *
	 * A caller who qualifies for an RBAC rule (simple or conditional) that
	 * bypasses multitenancy reads without the boundary (RBAC controls access),
	 * unless they explicitly asked for it with `_multi=true`, or hold a
	 * per-object grant.
	 *
	 * @param Schema $schema               The schema being read.
	 * @param bool   $multitenancyExplicit Whether the caller explicitly asked for multitenancy.
	 *
	 * @return bool True when the organisation filter must be emitted.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The flag is the request posture, mirrored.
	 */
	private function rbacKeepsOrganisationBoundary(Schema $schema, bool $multitenancyExplicit): bool {
		$userHasRbacAccess = $this->access->rbacHandler->hasConditionalRulesBypassingMultitenancy(
			schema: $schema,
			action: 'read'
		);

		// A per-object grant must never widen the tenant edge (ADR-002; design
		// D3c). The grant branch is OR-ed into the RBAC filter, so on a schema
		// whose conditional rules would otherwise SKIP the organisation filter a
		// grant would become a cross-tenant hole. Reached rows through a grant:
		// the tenant edge stands.
		if ($this->access->rbacHandler->currentCallerHoldsObjectGrants() === true) {
			return true;
		}

		// No RBAC access: apply multitenancy as normal. With RBAC access, only an
		// explicit `_multi=true` keeps the boundary to restrict results to the org.
		return $userHasRbacAccess === false || $multitenancyExplicit === true;
	}//end rbacKeepsOrganisationBoundary()

	/**
	 * Whether the organisation boundary of a default read carries a branch for
	 * the rows the caller's conditional `crossOrganisation` rules admit, which a
	 * renderer of its own (the aggregation fast path) cannot express.
	 *
	 * @param Schema $schema The schema being read.
	 *
	 * @return bool True when the boundary has a cross-organisation branch.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function organisationBoundaryHasCrossOrganisationBranch(Schema $schema): bool {
		return $this->access->rbacHandler->hasCrossOrganisationBranch(schema: $schema);
	}//end organisationBoundaryHasCrossOrganisationBranch()

	/**
	 * Whether a default read (no `_multi` asked for) waives the organisation
	 * boundary for this caller because RBAC governs the rows instead.
	 *
	 * The same decision {@see multitenancyApplies()} takes for a list, with the
	 * list's defaults (RBAC on, multitenancy on, not explicit), for a caller that
	 * renders the boundary in its own SQL (the aggregation fast path) and must
	 * agree with the list about which rows exist. A raw query that applied the
	 * boundary where the list waives it counted 0 of a teacher's 1189 readable
	 * rows (learniq attendance-record, measured 2026-10-02).
	 *
	 * @param Schema $schema The schema being read.
	 *
	 * @return bool True when the list would NOT apply the organisation filter.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function organisationBoundaryWaivedByRbac(Schema $schema): bool {
		$resolvedMultitenancy = $this->resolveMultitenancyFlag(
			_multitenancy: true,
			multitenancyExplicit: false,
			schema: $schema
		);

		$posture = new ReadPosture(rbac: true, multitenancy: $resolvedMultitenancy, multitenancyExplicit: false);
		return $this->multitenancyApplies(schema: $schema, posture: $posture) === false;
	}//end organisationBoundaryWaivedByRbac()

	/**
	 * Whether a default read (no `_multi` asked for) widens the organisation
	 * boundary by the rows with no organisation, because the caller's grant
	 * comes from the register cascade.
	 *
	 * The aggregation fast path renders the boundary in its own SQL and must
	 * agree with the list about which rows exist, so it asks this with the
	 * list's defaults (RBAC on, not explicit).
	 *
	 * @param Schema $schema The schema being read.
	 *
	 * @return bool True when the list's organisation filter also admits org-less rows.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-register-level-authorization-cascade
	 */
	public function organisationlessRowsAdmittedByRbac(Schema $schema): bool {
		return $this->organisationlessRowsAdmitted(
			schema: $schema,
			posture: new ReadPosture(rbac: true, multitenancy: true, multitenancyExplicit: false)
		);
	}//end organisationlessRowsAdmittedByRbac()

	/**
	 * Whether the organisation filter, where it applies, also admits the rows
	 * with no organisation.
	 *
	 * True only for a caller the REGISTER CASCADE grants on a schema with no
	 * authorization block of its own. A schema's own block keeps deciding
	 * through {@see multitenancyApplies()}, unchanged, and an explicit `_multi`
	 * keeps the strict filter, as it does for a schema's own rules.
	 *
	 * @param Schema      $schema  The schema being read.
	 * @param ReadPosture $posture The request posture: RBAC on, and whether multitenancy was asked for explicitly.
	 *
	 * @return bool True when org-less rows join the caller's organisation scope.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function organisationlessRowsAdmitted(Schema $schema, ReadPosture $posture): bool {
		if ($posture->rbac === false || $posture->multitenancyExplicit === true) {
			return false;
		}

		return $this->access->rbacHandler->admitsOrganisationlessRowsThroughCascade(schema: $schema, action: 'read');
	}//end organisationlessRowsAdmitted()

	/**
	 * Resolve the multitenancy flag based on public schema access and explicit request
	 *
	 * A schema with a `public` read rule bypasses multitenancy for an anonymous
	 * caller and an admin, UNLESS the caller explicitly requests multitenancy with
	 * _multi=true. A signed-in caller keeps it: they read other organisations'
	 * rows only through rules marked `crossOrganisation: true`.
	 *
	 * @param bool $_multitenancy Current multitenancy flag
	 * @param bool $multitenancyExplicit Whether multitenancy was explicitly requested
	 * @param Schema $schema Schema to check for public access
	 *
	 * @return bool Resolved multitenancy flag
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-when-inheritfrompublic-is-false-authenticated-users-must-not-qualify-for-public-rules
	 */
	public function resolveMultitenancyFlag(
		bool $_multitenancy,
		bool $multitenancyExplicit,
		Schema $schema,
	): bool {
		if ($this->organisationContextBounds() === true) {
			return true;
		}

		// Public schemas bypass multitenancy for anonymous callers and admins
		// UNLESS the caller explicitly set _multi=true.
		if ($_multitenancy === true && $multitenancyExplicit === false && $this->publicReadLiftsBoundary(schema: $schema) === true) {
			return false;
		}

		return $_multitenancy;
	}//end resolveMultitenancyFlag()

	/**
	 * Whether a schema's `public` read rule lifts the organisation boundary for this caller.
	 *
	 * @param Schema $schema The schema being read.
	 *
	 * @return bool True when the schema has a public read rule and the caller is one it lifts the boundary for.
	 */
	private function publicReadLiftsBoundary(Schema $schema): bool {
		$readGroups = ($schema->getAuthorization()['read'] ?? []);

		return $this->hasPublicReadAccess(readRules: $readGroups) === true
			&& $this->access->rbacHandler->publicReadLiftsOrganisationFilter(schema: $schema) === true;
	}//end publicReadLiftsBoundary()

	/**
	 * Check if authorization rules include public read access
	 *
	 * Supports both simple "public" and conditional {"group": "public", ...} rules.
	 *
	 * @param array $readRules Array of read authorization rules
	 *
	 * @return bool True if any rule grants public access
	 */
	private function hasPublicReadAccess(array $readRules): bool {
		foreach ($readRules as $rule) {
			// Simple rule: "public" string.
			if ($rule === 'public') {
				return true;
			}

			// Conditional rule: {"group": "public", ...}.
			if (is_array($rule) === true && ($rule['group'] ?? null) === 'public') {
				return true;
			}
		}

		return false;
	}//end hasPublicReadAccess()
}//end class
