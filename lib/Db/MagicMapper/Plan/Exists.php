<?php

/**
 * Exists: the left rows that have a visible match on the right.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper\Plan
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

namespace OCA\OpenRegister\Db\MagicMapper\Plan;

/**
 * Keeps the rows of its left side that have a match on the right, on its pairs of equal columns:
 * a correlated EXISTS, as SPARQL's FILTER EXISTS. MINUS is its opposite, `Minus`.
 *
 * The right side is a plan like any other, so its scans carry their access rules: a row is never
 * kept for a match the caller may not list (REQ-SEA-007, REQ-SAC-001). Without pairs a row is kept
 * when the right side yields any row.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper\Plan
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-E.2
 */
final class Exists extends PairedPlan {
}//end class
