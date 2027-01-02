<?php

/**
 * OpenRegister translation projection work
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

use OCA\OpenRegister\Kernel\Contracts\Core\TranslationProjectionInterface;

/**
 * What the translation projection works with: the deferred entries with their objects, and the projection port.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
final class TranslationProjectionWork {
	/**
	 * Bundle the services.
	 *
	 * @param DeferredEntryObjects           $entries    Runs the entries as the actor captured with them, each with its current object.
	 * @param TranslationProjectionInterface $projection The Core projection port (Kernel contract), bound by Core.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function __construct(
		public readonly DeferredEntryObjects $entries,
		public readonly TranslationProjectionInterface $projection,
	) {
	}//end __construct()
}//end class
