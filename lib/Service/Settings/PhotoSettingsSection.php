<?php

/**
 * OpenRegister photos settings section
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/integration-photos/spec.md#requirement-optional-gps-stripping
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Settings;

use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCP\IAppConfig;

/**
 * The `photos` block of the settings: whether GPS is dropped from a photo's cached EXIF, off by default.
 *
 * @spec openspec/specs/integration-photos/spec.md#requirement-optional-gps-stripping
 */
final class PhotoSettingsSection {

	/**
	 * The app config key of the photo GPS switch; PhotoExifCache reads the same key.
	 *
	 * @var string
	 */
	public const STRIP_GPS_KEY = 'photos.stripGps';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig Where the switch is stored.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * The stored block.
	 *
	 * @return array{stripGps: bool}
	 *
	 * @spec openspec/specs/integration-photos/spec.md#requirement-optional-gps-stripping
	 */
	public function read(): array {
		return ['stripGps' => $this->appConfig->getValueBool(AppIdentity::APP_ID, self::STRIP_GPS_KEY, false)];
	}//end read()

	/**
	 * Store the switch when the save carries it; anything else stores nothing.
	 *
	 * @param mixed $photos The submitted photos section; null stores nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/integration-photos/spec.md#requirement-optional-gps-stripping
	 */
	public function store(mixed $photos): void {
		if (is_array($photos) === false || array_key_exists('stripGps', $photos) === false) {
			return;
		}

		$this->appConfig->setValueBool(AppIdentity::APP_ID, self::STRIP_GPS_KEY, (bool) $photos['stripGps']);
	}//end store()
}//end class
