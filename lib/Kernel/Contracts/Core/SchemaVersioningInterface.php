<?php

/**
 * SchemaVersioningInterface: classify, version and log the schema changes an import makes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/schema-migration/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * The two roles a configuration import needs from Core's schema versioning service:
 * classify and version a change, and write it to the changelog.
 *
 * Configuration's ImportHandler takes this contract, so it no longer names the Core
 * class that implements it.
 *
 * @spec openspec/specs/schema-migration/spec.md
 */
interface SchemaVersioningInterface extends SchemaChangeClassifierInterface, SchemaChangelogInterface {
}//end interface
