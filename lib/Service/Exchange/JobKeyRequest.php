<?php

/**
 * OpenRegister JobKeyRequest
 *
 * Who starts which job, for which organisation, when a one-use key is stored.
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
 * @spec openspec/changes/archive/2026-12-05-exchange-encrypted-instance-export/design.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Exchange;

/**
 * The job a one-use key is stored for.
 *
 * @spec openspec/changes/archive/2026-12-05-exchange-encrypted-instance-export/design.md
 */
final class JobKeyRequest {

	/**
	 * Constructor.
	 *
	 * @param string $jobName      A name for the key.
	 * @param string $uid          The administrator starting the job.
	 * @param string $organisation The active organisation.
	 */
	public function __construct(
		public readonly string $jobName,
		public readonly string $uid,
		public readonly string $organisation,
	) {
	}//end __construct()
}//end class
