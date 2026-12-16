<?php

/**
 * NoteServiceInterface: the public surface of NoteService, for callers to type against.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Files
 * @package  OCA\OpenRegister\Files\Service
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

namespace OCA\OpenRegister\Kernel\Contracts;

use OCA\OpenRegister\Kernel\Contracts\Notes\NoteAuditInterface;
use OCA\OpenRegister\Kernel\Contracts\Notes\NoteCleanupInterface;
use OCA\OpenRegister\Kernel\Contracts\Notes\NoteLockInterface;
use OCA\OpenRegister\Kernel\Contracts\Notes\NoteReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Notes\NoteWriterInterface;

/**
 * Every public method of NoteService. Callers depend on the thinnest role that covers their use.
 */
interface NoteServiceInterface extends NoteReaderInterface, NoteWriterInterface, NoteLockInterface, NoteAuditInterface, NoteCleanupInterface {
}//end interface
