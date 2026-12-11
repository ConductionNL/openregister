<?php

/**
 * SelectionExportActionInterface: the built-in bulk action that exports a selection.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\BulkAction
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

namespace OCA\OpenRegister\BulkAction;

/**
 * The Tables page's export of a selection or a filtered set, as the built-in bulk actions list it.
 *
 * It sits in the Kernel component beside BulkActionInterface (ADR-013 Rule 1):
 * Processes registers it among its built-in actions; Configuration, which keeps
 * the export profiles, implements it.
 *
 * @spec openspec/specs/bulk-action-jobs/spec.md
 */
interface SelectionExportActionInterface extends StepBulkActionInterface {
}//end interface
