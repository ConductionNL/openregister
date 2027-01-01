<?php

/**
 * OpenRegister ScopedObjectFindOptions
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Contract\ObjectFindOptions;

/**
 * Find options for a read that stays in the register and schema it names.
 *
 * ObjectService::find() looks for a uuid that misses in its schema again across
 * the register's other schemas. A caller that resolves a moved object itself,
 * as the object page does with one cross-table search, passes these options so
 * that a miss is not searched for twice. The published options are unchanged.
 *
 * @spec exclude ADR-011 parameter object of the object read, not a capability of its own
 */
final class ScopedObjectFindOptions extends ObjectFindOptions {
}//end class
