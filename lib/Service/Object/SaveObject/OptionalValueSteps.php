<?php

/**
 * The optional steps a save runs over stored values: field encryption and a requested expiry.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object\SaveObject
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object\SaveObject;

use OCA\OpenRegister\Kernel\Contracts\Core\ExpiryRequestInterface;
use OCA\OpenRegister\Service\FieldEncryptionHandler;

/**
 * The optional value steps of a save. Each one is optional: a hand-built
 * fixture leaves it out, and the container always supplies it.
 *
 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
 */
final readonly class OptionalValueSteps {
	/**
	 * Constructor.
	 *
	 * @param ?FieldEncryptionHandler $fieldEncryption Field-level encryption handler.
	 * @param ?ExpiryRequestInterface $expiry          Stamps a requested expiry where the schema declares one.
	 */
	public function __construct(
		public ?FieldEncryptionHandler $fieldEncryption = null,
		public ?ExpiryRequestInterface $expiry = null,
	) {
	}//end __construct()
}//end class
