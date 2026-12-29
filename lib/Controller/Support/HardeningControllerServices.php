<?php

/**
 * OpenRegister HardeningController services
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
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

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Search\Service\Reporting\HardeningTemplateReport;
use OCA\OpenRegister\Service\Hardening\ElevationServiceInterface;
use OCA\OpenRegister\Service\Hardening\HardeningControlCatalogue;
use OCA\OpenRegister\Service\Hardening\HardeningFloorsInterface;
use OCA\OpenRegister\Service\Hardening\HardeningReportServiceInterface;
use OCA\OpenRegister\Service\Hardening\HardeningSettingsServiceInterface;
use InvalidArgumentException;
use OCA\OpenRegister\Service\Hardening\HardeningFloorExceptionInterface;

/**
 * The collaborators of HardeningController, wired by DI autowiring.
 *
 * @spec openspec/specs/instance-hardening/spec.md
 */
final class HardeningControllerServices {
	/**
	 * The declared controls' baselines and comparators.
	 *
	 * @var HardeningControlCatalogue
	 */
	private readonly HardeningControlCatalogue $catalogue;

	/**
	 * Bundle the services.
	 *
	 * @param HardeningReportServiceInterface $reportService Builds the report.
	 * @param HardeningSettingsServiceInterface $settingsService Applies a change, or refuses it.
	 * @param HardeningFloorsInterface $policy Reads the floors in force.
	 * @param ElevationServiceInterface $elevation Guards the administration writes with a fresh sign-in.
	 * @param HardeningTemplateReport $templateReport Answers the report route from the hardening-report template.
	 *
	 * @spec openspec/specs/instance-hardening/spec.md
	 */
	public function __construct(
		public readonly HardeningReportServiceInterface $reportService,
		public readonly HardeningSettingsServiceInterface $settingsService,
		public readonly HardeningFloorsInterface $policy,
		public readonly ElevationServiceInterface $elevation,
		public readonly HardeningTemplateReport $templateReport,
	) {
		$this->catalogue = new HardeningControlCatalogue();
	}//end __construct()

	/**
	 * The floors in force, each control's baseline and comparator, and the declared floors.
	 *
	 * @return array<string, mixed> The answer of the floors endpoint.
	 *
	 * @spec openspec/specs/instance-hardening/spec.md
	 */
	public function floorsAnswer(): array {
		$floors = $this->policy->floors();

		$baselines = [];
		$comparators = [];
		foreach (array_keys($floors) as $control) {
			$baselines[$control] = $this->catalogue->baseline(control: $control);
			$comparators[$control] = $this->catalogue->comparator(control: $control);
		}

		return [
				'floors' => $floors,
				'baselines' => $baselines,
				'comparators' => $comparators,
				'declared' => $this->policy->declaredFloors(),
			];
	}//end floorsAnswer()

	/**
	 * Apply the requested controls, then the allowed origins when the body names them.
	 *
	 * @param array<string, mixed> $body The request body
	 * @param string $requesterAddress The address the request came from; an allowlist may not lock it out.
	 *
	 * @return array<string, mixed> The controls as stored, and the origins when they were set
	 *
	 * @throws HardeningFloorExceptionInterface When a value would breach a floor
	 * @throws InvalidArgumentException When a control or origin is not valid
	 *
	 * @spec openspec/specs/instance-hardening/spec.md
	 */
	public function appliedHardening(array $body, string $requesterAddress): array {
		$answer = ['controls' => $this->appliedControls(requested: ($body['controls'] ?? []))];

		if (array_key_exists('allowedOrigins', $body) === true && is_array($body['allowedOrigins']) === true) {
			$answer['allowedOrigins'] = $this->settingsService->setAllowedOrigins(origins: $body['allowedOrigins']);
		}

		if (array_key_exists('addressAllowlists', $body) === true && is_array($body['addressAllowlists']) === true) {
			$answer['addressAllowlists'] = $this->appliedAddressAllowlists(
				requested: $body['addressAllowlists'],
				requesterAddress: $requesterAddress
			);
		}

		return $answer;
	}//end appliedHardening()

	/**
	 * Store each requested surface's address allowlist, checked against the address this request comes from.
	 *
	 * @param array<mixed, mixed> $requested Surface (`admin`, `api`) to its list of addresses and ranges
	 * @param string $requesterAddress The address the request came from.
	 *
	 * @return array<string, array<int, string>> Each surface with the list now in force
	 *
	 * @throws InvalidArgumentException When a surface, a list or an entry is not valid, or a list would lock this request out
	 *
	 * @spec openspec/specs/instance-hardening/spec.md#requirement-a-scope-may-require-a-second-factor-and-a-surface-may-be-bound-to-addresses-req-ihc-003
	 */
	private function appliedAddressAllowlists(array $requested, string $requesterAddress): array {
		$lists = [];
		foreach ($requested as $surface => $entries) {
			if (is_array($entries) === false) {
				throw new InvalidArgumentException('Each address allowlist must be a list of addresses and ranges.');
			}

			$lists[(string)$surface] = $this->settingsService->setAddressAllowlist(
				surface: (string)$surface,
				entries: array_values($entries),
				requesterAddress: $requesterAddress
			);
		}

		return $lists;
	}//end appliedAddressAllowlists()

	/**
	 * Store each requested control value; a body without a controls map sets none.
	 *
	 * @param mixed $requested The `controls` of the body
	 *
	 * @return array<string, int> Each control with the value as stored
	 *
	 * @throws HardeningFloorExceptionInterface When a value would breach a floor
	 * @throws InvalidArgumentException When a control is not valid
	 */
	private function appliedControls(mixed $requested): array {
		$controls = [];
		if (is_array($requested) === true) {
			foreach ($requested as $control => $value) {
				$controls[$control] = $this->settingsService->setControl(
					control: (string)$control,
					value: (int)$value
				);
			}
		}

		return $controls;
	}//end appliedControls()

	/**
	 * Store each requested floor.
	 *
	 * @param array<string, mixed> $requested The floors of the body, by control
	 *
	 * @return array<string, int> Each control with the floor as stored
	 *
	 * @throws HardeningFloorExceptionInterface When a floor would breach the declared minimum
	 * @throws InvalidArgumentException When a control is not valid
	 *
	 * @spec openspec/specs/instance-hardening/spec.md
	 */
	public function appliedFloors(array $requested): array {
		$applied = [];
		foreach ($requested as $control => $floor) {
			$applied[$control] = $this->settingsService->setFloor(
				control: (string)$control,
				floor: (int)$floor
			);
		}

		return $applied;
	}//end appliedFloors()
}//end class
