<?php

/**
 * Whether API calls are recorded, and who is making the current one.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ApiCaller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/api-surface-governance/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ApiCaller;

use OCP\IAppConfig;
use OCP\IUserSession;
use Throwable;

/**
 * The switch that turns the caller record on or off, and the caller's name.
 *
 * Neither ever throws: a switch that cannot be read means the record is off,
 * and a session that cannot be read means an anonymous caller.
 *
 * @spec openspec/specs/api-surface-governance/spec.md
 */
final class ApiCallRecordingContext {

	/**
	 * The app the switch lives under.
	 *
	 * @var string
	 */
	private const APP_ID = 'openregister';

	/**
	 * Constructor.
	 *
	 * @param IUserSession $userSession Names the caller.
	 * @param IAppConfig   $appConfig   Reads the switch.
	 *
	 * @spec openspec/specs/api-surface-governance/spec.md
	 */
	public function __construct(
		private readonly IUserSession $userSession,
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * Whether the record is switched on.
	 *
	 * @return bool True when calls are recorded; false when the switch is off or unreadable.
	 *
	 * @spec openspec/specs/api-surface-governance/spec.md
	 */
	public function isEnabled(): bool {
		try {
			return $this->appConfig->getValueBool(self::APP_ID, ApiCallRecorder::ENABLED_KEY, true);
		} catch (Throwable) {
			return false;
		}

	}//end isEnabled()

	/**
	 * The caller making the current request.
	 *
	 * @return string The Nextcloud uid, or the empty string for anonymous.
	 *
	 * @spec openspec/specs/api-surface-governance/spec.md
	 */
	public function principal(): string {
		try {
			$user = $this->userSession->getUser();
			if ($user !== null) {
				return $user->getUID();
			}
		} catch (Throwable) {
			return '';
		}

		return '';

	}//end principal()
}//end class
