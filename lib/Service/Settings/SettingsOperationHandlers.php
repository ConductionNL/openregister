<?php

/**
 * SettingsOperationHandlers — the operational handlers the SettingsService facade delegates to.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Settings;

use OCA\OpenRegister\Service\ConfigurationDeployment\SettingsDraftGate;

/**
 * The handlers behind the SettingsService operations that are not one settings
 * domain (mass validation, search backend, cache) and the draft gate that
 * stages settings writes, handed to SettingsService as one bundle.
 */
final class SettingsOperationHandlers {

	/**
	 * Constructor.
	 *
	 * @param ValidationOperationsHandler|null $validation    Validation operations handler.
	 * @param SearchBackendHandler|null        $searchBackend Search backend handler.
	 * @param CacheSettingsHandler|null        $cache         Cache settings handler.
	 * @param SettingsDraftGate|null           $draftGate     Draft gate staging writes when drafting is on.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly ?ValidationOperationsHandler $validation=null,
		public readonly ?SearchBackendHandler $searchBackend=null,
		public readonly ?CacheSettingsHandler $cache=null,
		public readonly ?SettingsDraftGate $draftGate=null,
	) {
	}//end __construct()
}//end class
