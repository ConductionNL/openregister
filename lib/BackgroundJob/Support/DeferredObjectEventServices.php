<?php

/**
 * OpenRegister deferred object event services
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob\Support;


/**
 * What a deferred object event needs: the re-read and the acting user, and the dispatcher and log.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
final class DeferredObjectEventServices {
	/**
	 * Bundle the services.
	 *
	 * @param DeferredObjectEventInputs   $inputs   The mappers for the scoped re-read and the acting user.
	 * @param DeferredObjectEventPlatform $platform Event dispatcher and logger.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function __construct(
		public readonly DeferredObjectEventInputs $inputs,
		public readonly DeferredObjectEventPlatform $platform,
	) {
	}//end __construct()
}//end class
