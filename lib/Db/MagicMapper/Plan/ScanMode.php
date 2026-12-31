<?php

/**
 * ScanMode: whether a plan scan reads rows or unpivots them into triples.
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
 * How a `Scan` reads its table.
 *
 * `ROWS` yields one row per object with a column per property. `UNPIVOT` yields one
 * `(subject, predicate, object, datatype, lang)` row per non-null property the caller may read.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-D.2
 */
enum ScanMode: string {
	case ROWS    = 'rows';
	case UNPIVOT = 'unpivot';
}//end enum
