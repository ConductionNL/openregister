<?php

/**
 * OpenRegister deferred entry forwarding
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob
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

namespace OCA\OpenRegister\BackgroundJob;

use OCA\OpenRegister\Kernel\Contracts\Core\ActorForwardedRunInterface;
use OCA\OpenRegister\Service\Deferral\DeferredEntryObjectResolverInterface;

/**
 * How a deferred-entry job reaches its entries: the run under the actor the entries captured, and
 * the stale-safe re-read of each entry's object.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
final class DeferredEntryForwarding {
	/**
	 * Bundle the services.
	 *
	 * @param ActorForwardedRunInterface           $forwarded Runs the work as the actor captured with the entries.
	 * @param DeferredEntryObjectResolverInterface $resolver  Re-reads the entry's object; null when gone or soft-deleted.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function __construct(
		public readonly ActorForwardedRunInterface $forwarded,
		public readonly DeferredEntryObjectResolverInterface $resolver,
	) {
	}//end __construct()
}//end class
