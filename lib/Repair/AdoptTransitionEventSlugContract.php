<?php

/**
 * Repair step that writes down an instance's transition-event slug contract.
 *
 * @category Repair
 * @package  OCA\OpenRegister\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Repair;

use OCA\OpenRegister\Service\Lifecycle\TransitionEventScope;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;

/**
 * Records the slug contract on an instance that never chose, and says so in the upgrade output.
 *
 * `ObjectTransitionedEvent` now carries the register and schema SLUGS by
 * default (Ruben, 8 Dec 2026, #4075), which wakes listeners that compared them
 * to slugs and never ran. An instance that never set
 * `transition_event_slug_contract` gets `yes` written down, so the setting is
 * visible in its app config and an admin can switch it to `no`. An instance
 * that chose either value keeps it. Idempotent: a second run finds the key set
 * and writes nothing.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
class AdoptTransitionEventSlugContract implements IRepairStep {

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig The app config holding the flag.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * The step's name, as shown by `occ upgrade`.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	#[\Override]
	public function getName(): string {
		return 'Record the slug contract of ObjectTransitionedEvent';
	}//end getName()

	/**
	 * Write `yes` when the instance never chose; leave a chosen value alone.
	 *
	 * @param IOutput $output The upgrade output.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	#[\Override]
	public function run(IOutput $output): void {
		$key = TransitionEventScope::SLUG_CONTRACT_FLAG;
		if ($this->appConfig->hasKey('openregister', $key) === true) {
			$output->info(
				sprintf('%s is already set to "%s"; left unchanged', $key, $this->appConfig->getValueString('openregister', $key))
			);
			return;
		}

		$this->appConfig->setValueString('openregister', $key, TransitionEventScope::SLUG_CONTRACT_DEFAULT);
		self::announce(output: $output, key: $key);
	}//end run()

	/**
	 * Tell the administrator the event now carries slugs, and how to keep the ids.
	 *
	 * @param IOutput $output The repair output.
	 * @param string  $key    The app config key of the slug contract.
	 *
	 * @return void
	 */
	private static function announce(IOutput $output, string $key): void {
		$output->info(
			sprintf(
				'ObjectTransitionedEvent now carries register and schema slugs (%s=yes). '
				. 'Listeners that filter on slugs start running. To keep the ids: occ config:app:set openregister %s --value=no',
				$key,
				$key
			)
		);
	}//end announce()
}//end class
