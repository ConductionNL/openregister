<?php

/**
 * OpenRegister JobKeyCredential
 *
 * The one-use job key a background job names in its argument, and the organisation it runs for.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Exchange
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-an-instance-set-can-be-encrypted-with-a-passphrase-or-an-export-key
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Exchange;

/**
 * Which job key a job reads back, and for which organisation.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-an-instance-set-can-be-encrypted-with-a-passphrase-or-an-export-key
 */
final class JobKeyCredential {

	/**
	 * Constructor.
	 *
	 * @param string $credentialId The credential id from the job argument.
	 * @param string $organisation The organisation the job runs for.
	 */
	public function __construct(
		public readonly string $credentialId,
		public readonly string $organisation,
	) {
	}//end __construct()
}//end class
