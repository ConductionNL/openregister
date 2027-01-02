<?php

/**
 * The envelope logic and the connection a field-encryption command reads and rewrites rows with.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Command
 * @package  OCA\OpenRegister\Command
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/field-level-encryption/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Command;

use OCA\OpenRegister\Kernel\Contracts\Core\FieldEncryptionHandlerInterface;
use OCP\IDBConnection;

/**
 * The envelope logic and the connection a field-encryption command reads and rewrites rows with.
 *
 * @spec openspec/specs/field-level-encryption/spec.md
 */
final class EncryptedColumns {
	/**
	 * Bundle the services.
	 *
	 * @param FieldEncryptionHandlerInterface $encryption Envelope encrypt, rewrap and detection logic.
	 * @param IDBConnection                   $db         Database connection for native SELECT/UPDATE.
	 *
	 * @spec openspec/specs/field-level-encryption/spec.md
	 */
	public function __construct(
		public readonly FieldEncryptionHandlerInterface $encryption,
		public readonly IDBConnection $db,
	) {
	}//end __construct()
}//end class
