<?php

/**
 * InstanceSetConfigurationPorts: the configuration import and tracking an instance set loads through.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

use OCA\OpenRegister\Db\ConfigurationMapperInterface;
use OCA\OpenRegister\Service\ConfigurationTransferInterface;

/**
 * The configuration import that takes one register export, and the mapper that tracks each loaded register.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-instance-serialises-and-loads-without-secrets-req-ipc-005
 */
final class InstanceSetConfigurationPorts {

	/**
	 * Constructor.
	 *
	 * @param ConfigurationTransferInterface $transfer       Imports one register export.
	 * @param ConfigurationMapperInterface   $configurations Tracks each loaded register.
	 */
	public function __construct(
		public readonly ConfigurationTransferInterface $transfer,
		public readonly ConfigurationMapperInterface $configurations,
	) {
	}//end __construct()
}//end class
