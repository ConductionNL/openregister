<?php

/**
 * Core port role: the object rows a retention recalculation reads and rewrites.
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
 * The object rows a retention recalculation reads and rewrites.
 *
 * Finds the source record, finds the records that relate to it, stores their
 * new destruction date, and drops the request-scoped table memos first so a
 * table created in the same request is seen. Implemented by Db/MagicMapper
 * through Db/MagicMapperInterface, which extends this port.
 *
 * @spec openspec/specs/retention-management/spec.md#requirement-the-destruction-date-follows-its-source-date-under-every-method
 */
interface RetentionRecordRowsInterface extends ObjectRowStoreInterface, ObjectReaderBatchInterface {

	/**
	 * Drop the request-scoped table memos.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/retention-management/spec.md#requirement-the-destruction-date-follows-its-source-date-under-every-method
	 */
	public function invalidateTableMemos(): void;
}//end interface
