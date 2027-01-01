<?php

/**
 * AppSettingsInterface: reads and updates the openregister application settings, and runs the settings-page maintenance actions.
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

use OCA\OpenRegister\Kernel\Contracts\Settings\DeckDefaultsInterface;
use OCA\OpenRegister\Kernel\Contracts\Settings\ObjectValidationRunInterface;
use OCA\OpenRegister\Kernel\Contracts\Settings\SettingsCacheInterface;
use OCA\OpenRegister\Kernel\Contracts\Settings\SettingsDocumentInterface;
use OCA\OpenRegister\Kernel\Contracts\Settings\SettingsFormattingInterface;
use OCA\OpenRegister\Kernel\Contracts\Settings\SettingsSectionReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Settings\SettingsSectionWriterInterface;

/**
 * Reads and updates the OpenRegister application settings, and runs the settings-page maintenance actions.
 * Implemented by Service\SettingsService.
 *
 * The union of seven roles under Kernel/Contracts/Settings; a caller may depend on the thinnest
 * role that covers its use.
 */
interface AppSettingsInterface extends
	SettingsDocumentInterface, SettingsSectionReaderInterface, SettingsSectionWriterInterface, SettingsCacheInterface,
	ObjectValidationRunInterface, DeckDefaultsInterface, SettingsFormattingInterface
{
}//end interface
