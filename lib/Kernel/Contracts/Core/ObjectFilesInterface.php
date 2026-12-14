<?php

/**
 * ObjectFilesInterface: reading and writing an object's files through FileService.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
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

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * For callers that both read and write an object's files.
 *
 * Core resolves it (ServiceRegistrar) to the service behind the stored-file ports; the Files
 * area's FileServiceInterface extends it, so it is a port either side may name.
 */
interface ObjectFilesInterface extends StoredFileReaderInterface, StoredFileWriterInterface {
}//end interface
