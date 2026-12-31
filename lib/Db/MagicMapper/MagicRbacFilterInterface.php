<?php

/**
 * MagicRbacFilterInterface: The row filters and raw-SQL conditions of the RBAC questions the magic search asks.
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

/**
 * The row filters and raw-SQL conditions of the RBAC questions the magic search asks.
 * Each method is documented on MagicRbacHandler, its only implementation.
 */
interface MagicRbacFilterInterface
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
}//end interface
