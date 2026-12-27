<?php

/**
 * OpenRegister deferred object event outputs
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

use OCA\OpenRegister\Db\MagicMapper\DeferredEventSnapshots;

/**
 * Where a deferred object event dispatch goes: the event platform and the stored snapshots.
 *
 * @spec openspec/changes/object-write-sub-500ms/specs/object-write-performance/spec.md
 */
final class DeferredObjectEventOutputs {
	/**
	 * Bundle the services.
	 *
	 * @param DeferredObjectEventPlatform $platform  The event dispatcher and log.
	 * @param DeferredEventSnapshots      $snapshots The snapshots stored with the deferred events.
	 *
	 * @spec openspec/changes/object-write-sub-500ms/specs/object-write-performance/spec.md
	 */
	public function __construct(
		public readonly DeferredObjectEventPlatform $platform,
		public readonly DeferredEventSnapshots $snapshots,
	) {
	}//end __construct()
}//end class
