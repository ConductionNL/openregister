<?php

/**
 * The records FolderManagementHandler reads and writes folder ids on: objects, registers and the register folder bookkeeping.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterFolderRecordsInterface;

/**
 * The records FolderManagementHandler reads and writes folder ids on: objects, registers and the register folder bookkeeping.
 *
 * @spec openspec/specs/platform-provided-capabilities/spec.md#REQ-PPC-006
 */
final readonly class FolderRecordMappers {
	/**
	 * Bundle the collaborators.
	 *
	 * @param MagicMapperInterface           $objectEntityMapper Mapper for object entities.
	 * @param RegisterMapperInterface        $registerMapper     Mapper for registers.
	 * @param RegisterFolderRecordsInterface $folderRecorder     Records a register's folder id as bookkeeping.
	 */
	public function __construct(
		public MagicMapperInterface $objectEntityMapper,
		public RegisterMapperInterface $registerMapper,
		public RegisterFolderRecordsInterface $folderRecorder,
	) {
	}//end __construct()
}//end class
