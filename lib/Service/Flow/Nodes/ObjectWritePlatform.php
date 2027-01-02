<?php

/**
 * The platform services the object-write step reads: the run's user and the write ceiling.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCP\IAppConfig;
use OCP\IUserManager;

/**
 * The platform services the object-write step reads: the run's user and the write ceiling.
 *
 * @spec openspec/specs/flow-object-write-node/spec.md
 */
final class ObjectWritePlatform {
	/**
	 * Writes one step execution may perform when it declares no `maxWrites`.
	 *
	 * Matches `FlowEngine::MAX_TRANSITIONS`'s order of magnitude so the two
	 * ceilings read as a pair. It is load-bearing rather than decorative:
	 * `openregister.synchronization-run` emits one item per synchronised object,
	 * so `sync -> object-write` is a pipeline whose item count comes from an
	 * external source. Without a cap that pair is a write amplifier bounded only
	 * by the size of someone else's API.
	 *
	 * @var integer
	 */
	private const DEFAULT_MAX_WRITES = 1000;

	/**
	 * App id the instance-wide cap default is read from.
	 *
	 * @var string
	 */
	private const APP_ID = 'openregister';

	/**
	 * App-config key holding the instance-wide cap default.
	 *
	 * @var string
	 */
	private const MAX_WRITES_KEY = 'flowObjectWriteMaxWrites';

	/**
	 * Bundle the services.
	 *
	 * @param IUserManager                 $userManager Resolves the user the run acts as.
	 * @param IAppConfig                   $appConfig   Holds the per-step write ceiling.
	 * @param ObjectWriteLifecycleServices $lifecycle   Lets a `lifecycle: import` write keep and move its state.
	 * @param ObjectWriteChecks            $checks      Validates a simulated write and decides owner assignment.
	 */
	public function __construct(
		public readonly IUserManager $userManager,
		public readonly IAppConfig $appConfig,
		public readonly ObjectWriteLifecycleServices $lifecycle = new ObjectWriteLifecycleServices(),
		public readonly ObjectWriteChecks $checks = new ObjectWriteChecks(),
	) {
	}//end __construct()

	/**
	 * The account a uid names, as the directory spells it, or null when nobody answers to it.
	 *
	 * @param string $uid The uid.
	 *
	 * @return string|null The account's uid, or null.
	 *
	 * @spec openspec/changes/flow-write-owner/specs/flow-object-write-node/spec.md
	 */
	public function accountOf(string $uid): ?string {
		return $this->userManager->get($uid)?->getUID();
	}//end accountOf()

	/**
	 * The cap a step execution stays within when it declares no `maxWrites`: the
	 * instance-wide app-config value, or DEFAULT_MAX_WRITES when that is unset or below 1.
	 *
	 * @return int The cap.
	 *
	 * @spec openspec/specs/flow-object-write-node/spec.md
	 */
	public function defaultWriteCap(): int {
		$default = $this->appConfig->getValueInt(self::APP_ID, self::MAX_WRITES_KEY, self::DEFAULT_MAX_WRITES);
		if ($default < 1) {
			return self::DEFAULT_MAX_WRITES;
		}

		return $default;
	}//end defaultWriteCap()
}//end class
