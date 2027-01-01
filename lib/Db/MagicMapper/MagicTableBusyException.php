<?php

/**
 * MagicTableBusyException: a magic table is being built by another request.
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
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use RuntimeException;

/**
 * The build lock of a magic table was not free within its wait; the write can be retried.
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */
final class MagicTableBusyException extends RuntimeException {
}//end class
