<?php
/**
 * FieldEnvelopeOpenerInterface: recognises and opens a field-encrypted value.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * Recognises an OpenRegister field-encryption envelope and opens it.
 *
 * Implemented by \OCA\OpenRegister\Service\FieldEncryptionHandler (Core); the instance-set
 * serialiser (Configuration) reaches it only through this contract (ADR-013 Rule 1).
 */
interface FieldEnvelopeOpenerInterface {

	/**
	 * Whether a value is an OpenRegister v1 encryption envelope.
	 *
	 * @param mixed $value The value to inspect.
	 *
	 * @return bool True when the value is a string carrying the envelope prefix.
	 */
	public function isEnvelope(mixed $value): bool;

	/**
	 * Decrypt an envelope back to its plaintext.
	 *
	 * @param string $envelope The envelope.
	 *
	 * @return string The plaintext.
	 *
	 * @throws \Exception When the value is not an envelope or cannot be decrypted; never swallowed.
	 */
	public function decryptValue(string $envelope): string;
}//end interface
