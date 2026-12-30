<?php

/**
 * The key ring and the encrypted columns a key rotation rewraps.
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

use OCA\OpenRegister\Service\FieldEncryptionKeyRing;

/**
 * The key ring and the encrypted columns a key rotation rewraps.
 *
 * @spec openspec/specs/field-level-encryption/spec.md
 */
final class FieldKeyRewrap {
	/**
	 * Bundle the services.
	 *
	 * @param FieldEncryptionKeyRing $keyRing The keys, and which one is active.
	 * @param EncryptedColumns       $columns The envelope logic and the connection.
	 *
	 * @spec openspec/specs/field-level-encryption/spec.md
	 */
	public function __construct(
		public readonly FieldEncryptionKeyRing $keyRing,
		public readonly EncryptedColumns $columns,
	) {
	}//end __construct()
}//end class
