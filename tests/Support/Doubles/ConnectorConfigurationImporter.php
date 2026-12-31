<?php

/**
 * The shape of OpenConnector's configuration service, for test doubles.
 *
 * ImportHandler holds that service untyped because OpenConnector is optional; a test mocks this interface instead of adding importConfiguration() to stdClass (PHPUnit 12 removed MockBuilder::addMethods()).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Support\Doubles
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Support\Doubles;

interface ConnectorConfigurationImporter
{
	/**
	 * Import the OpenConnector part of a configuration.
	 *
	 * @param array $data The configuration data.
	 *
	 * @return array The imported entities by type.
	 */
	public function importConfiguration(array $data): array;
}//end interface
