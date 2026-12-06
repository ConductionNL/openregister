<?php

/**
 * OpenRegister PackChangedException
 *
 * Raised when an update names the version of a migration pack it was based
 * on, and the stored pack has been saved since.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Exception
 * @package  OCA\OpenRegister\Exception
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

namespace OCA\OpenRegister\Exception;

/**
 * An update refused because someone else saved the pack after the caller read it.
 *
 * The error responder answers it with 409 `pack-changed`. The pack is left as
 * the other save stored it.
 *
 * @spec openspec/changes/archive/2026-12-05-migration-pack-editor-ui/specs/migration-mapping-packs/spec.md#requirement-administrators-must-be-able-to-list-and-edit-migration-packs-in-the-openregister-ui
 */
class PackChangedException extends MigrationPackRefusedException {
}//end class
