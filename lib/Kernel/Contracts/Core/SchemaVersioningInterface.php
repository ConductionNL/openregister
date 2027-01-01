<?php

/**
 * SchemaVersioningInterface: classify a schema change and record it, as one type.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * The two roles of schema evolution an import needs, named as one type.
 *
 * It replaces the intersection type `SchemaChangeClassifierInterface&SchemaChangelogInterface`, which
 * phpmd could not parse, so a file declaring it never got a phpmd result (#23227).
 * {@see \OCA\OpenRegister\Kernel\Contracts\Core\SchemaEvolutionInterface} extends it.
 */
interface SchemaVersioningInterface extends SchemaChangeClassifierInterface, SchemaChangelogInterface
{
}//end interface
