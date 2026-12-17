<?php

/**
 * MagicRbacQueryInterface: the RBAC questions the magic search asks.
 *
 * @category Handler
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use OCA\OpenRegister\Db\Schema;
use OCP\DB\QueryBuilder\IQueryBuilder;

/**
 * The part of {@see MagicRbacHandler} that MagicSearchHandler uses: row filters,
 * their raw-SQL form, and the organisation-boundary questions. Each method is
 * documented on MagicRbacHandler, its only implementation.
 */
interface MagicRbacQueryInterface
{

    /**
     * Apply the caller's RBAC row filters to a query builder.
     *
     * @param RbacFilterCall $call The query builder, schema, action and column prefix.
     *
     * @return void Nothing; the query builder is narrowed in place.
     */
    public function applyRbacFilters(RbacFilterCall $call): void;

    /**
     * Narrow an administrator's read by data classification, token ceiling included.
     *
     * @param RbacFilterCall $call The query builder, schema, action and column prefix.
     *
     * @return void Nothing; the query builder is narrowed in place.
     */
    public function applyAdministratorClassification(RbacFilterCall $call): void;

    /**
     * The administrator classification limit as a raw SQL condition.
     *
     * @param RbacAccessCall $call The schema, action, column prefix and table of the read.
     *
     * @return string|null The condition, or null when none applies.
     */
    public function administratorClassificationSql(RbacAccessCall $call): ?string;

    /**
     * The bypass flag and the SQL conditions of one access call; fails closed.
     *
     * @param RbacAccessCall $call The schema, action, column prefix and table of the read.
     *
     * @return array{bypass: bool, conditions: string[]} The bypass flag and the SQL conditions.
     */
    public function buildRbacConditionsSql(RbacAccessCall $call): array;

    /**
     * Whether the current caller holds any object-level grant.
     *
     * @return bool True when the caller holds a grant.
     */
    public function currentCallerHoldsObjectGrants(): bool;

    /**
     * The current user's id.
     *
     * @return string|null The user id, or null without a user.
     */
    public function getCurrentUserId(): ?string;

    /**
     * Whether a public read rule lifts the organisation filter for this schema.
     *
     * @param Schema $schema The schema read.
     *
     * @return bool True when the filter is lifted.
     */
    public function publicReadLiftsOrganisationFilter(Schema $schema): bool;

    /**
     * Whether the schema's rules admit rows across organisations for the caller.
     *
     * @param Schema $schema The schema read.
     *
     * @return bool True when a cross-organisation branch applies.
     */
    public function hasCrossOrganisationBranch(Schema $schema): bool;

    /**
     * The cross-organisation branch as a query builder expression.
     *
     * @param IQueryBuilder $qb     The query builder the branch is built for.
     * @param Schema        $schema The schema read.
     *
     * @return mixed The expression, or null when none applies.
     */
    public function getCrossOrganisationBranch(IQueryBuilder $qb, Schema $schema): mixed;

    /**
     * The cross-organisation branch as raw SQL.
     *
     * @param Schema $schema The schema read.
     *
     * @return string|null The condition, or null when none applies.
     */
    public function getCrossOrganisationBranchSql(Schema $schema): ?string;

    /**
     * Whether a conditional rule lets the caller past the multitenancy filter.
     *
     * @param Schema $schema The schema read.
     * @param string $action The action asked, default read.
     *
     * @return bool True when a rule bypasses the filter.
     */
    public function hasConditionalRulesBypassingMultitenancy(Schema $schema, string $action = 'read'): bool;

    /**
     * Whether rows without an organisation are admitted through a cascading rule.
     *
     * @param Schema $schema The schema read.
     * @param string $action The action asked, default read.
     *
     * @return bool True when such rows are admitted.
     */
    public function admitsOrganisationlessRowsThroughCascade(Schema $schema, string $action = 'read'): bool;
}//end interface
