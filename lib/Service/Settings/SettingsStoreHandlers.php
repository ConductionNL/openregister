<?php

/**
 * SettingsStoreHandlers — the per-domain settings stores the SettingsService facade delegates to.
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

/**
 * The handlers that read and write one settings domain each (LLM, files,
 * object retention, configuration), handed to SettingsService as one bundle.
 */
final class SettingsStoreHandlers {

	/**
	 * Constructor.
	 *
	 * @param LlmSettingsHandler|null           $llm           LLM settings handler.
	 * @param FileSettingsHandler|null          $file          File settings handler.
	 * @param ObjectRetentionHandler|null       $retention     Object retention handler.
	 * @param ConfigurationSettingsHandler|null $configuration Configuration settings handler.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly ?LlmSettingsHandler $llm=null,
		public readonly ?FileSettingsHandler $file=null,
		public readonly ?ObjectRetentionHandler $retention=null,
		public readonly ?ConfigurationSettingsHandler $configuration=null,
	) {
	}//end __construct()
}//end class
