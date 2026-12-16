<?php

/**
 * Core port: reading objects out of the register/schema tables.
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
 * What a caller outside Core reads of the stored objects (core.md section 3.2).
 *
 * Implemented by Db/MagicMapper; the methods are the mapper's own, so the
 * access checks, the timing and the failures are the ones the mapper has today.
 * It is the union of its roles: a caller that needs one of them types against that role.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface ObjectReaderInterface extends
	ObjectReaderBatchInterface,
	ObjectReaderCountInterface,
	ObjectReaderFindInterface,
	ObjectReaderListingInterface,
	ObjectReaderSeenInterface,
	ObjectReaderTableFindInterface,
	ObjectReaderTranslatableInterface {
}//end interface
