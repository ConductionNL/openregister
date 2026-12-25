<?php

/**
 * ClearanceResolver: a principal's clearance on one classification scale.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use Psr\Log\LoggerInterface;

/**
 * Resolves the level a principal is cleared to.
 *
 * The highest level among the groups they hold wins. A principal no mapping
 * names takes the declared default, and the lowest level when none is
 * declared. An administrator takes the top level, unless the scale binds
 * administrators to the group mappings. The default is the
 * minimally cleared corner: an unmapped principal is never widened by accident.
 *
 * @spec openspec/specs/classification-clearance/spec.md#requirement-a-principals-clearance-comes-from-declared-group-mappings
 */
final class ClearanceResolver {

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Receives the warning for an unresolvable principal.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The clearance of a principal.
	 *
	 * @param ClassificationScale $scale     The schema's scale.
	 * @param string|null         $principal The user id, null when anonymous.
	 * @param array<int, string>  $groups    The groups the principal holds.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/classification-clearance/spec.md#requirement-a-principals-clearance-comes-from-declared-group-mappings
	 */
	public function resolve(ClassificationScale $scale, ?string $principal, array $groups): string {
		$best = $this->highestHeld(scale: $scale, groups: $groups);
		if ($best !== null) {
			return $best;
		}

		$default = $scale->defaultClearance();
		if ($scale->clearanceRules()->mappings() !== []) {
			$this->logger->warning(
				'Classification clearance for "' . ($principal ?? 'anonymous') . '" could not be resolved from any group; using default "' . $default . '"'
			);
		}

		return $default;
	}//end resolve()

	/**
	 * The highest known level a mapping gives one of the groups, or null when none does.
	 *
	 * @param ClassificationScale $scale  The schema's scale.
	 * @param array<int, string>  $groups The groups the principal holds.
	 *
	 * @return string|null
	 */
	private function highestHeld(ClassificationScale $scale, array $groups): ?string {
		$best = null;
		foreach ($this->heldLevels(scale: $scale, groups: $groups) as $level) {
			if ($best === null || $scale->rankOf(label: $level) > $scale->rankOf(label: $best)) {
				$best = $level;
			}
		}

		return $best;
	}//end highestHeld()

	/**
	 * The known levels the scale's mappings give the groups.
	 *
	 * @param ClassificationScale $scale  The schema's scale.
	 * @param array<int, string>  $groups The groups the principal holds.
	 *
	 * @return array<int, string>
	 */
	private function heldLevels(ClassificationScale $scale, array $groups): array {
		$levels = [];
		foreach ($scale->clearanceRules()->mappings() as $entry) {
			$level = ($entry['level'] ?? null);
			if (in_array(($entry['group'] ?? null), $groups, true) === true && $scale->isKnown(label: $level) === true) {
				$levels[] = $level;
			}
		}

		return $levels;
	}//end heldLevels()

	/**
	 * The clearance of an administrator.
	 *
	 * The top level, the existing admin bypass; on a scale that binds
	 * administrators, the clearance their groups give them, as for anyone else.
	 *
	 * @param ClassificationScale $scale     The schema's scale.
	 * @param array<int, string>  $groups    The groups the administrator holds.
	 * @param string|null         $principal The administrator's user id, for the warning.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/classification-clearance/spec.md#requirement-a-principals-clearance-comes-from-declared-group-mappings
	 * @spec openspec/specs/classification-clearance/spec.md#requirement-a-scale-may-bind-administrators-to-their-group-clearance
	 */
	public function forAdministrator(ClassificationScale $scale, array $groups=[], ?string $principal=null): string {
		if ($scale->clearanceRules()->bindsAdministrators() === true) {
			return $this->resolve(scale: $scale, principal: $principal, groups: $groups);
		}

		return $scale->highest();
	}//end forAdministrator()
}//end class
