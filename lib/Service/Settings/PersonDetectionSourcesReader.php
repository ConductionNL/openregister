<?php

/**
 * OpenRegister Person Detection Sources Reader
 *
 * Reads the person-detection sources and the capacity policy out of the stored file settings.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/archive/2026-12-05-archive-members-are-searchable/specs
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Settings;

use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\CapacityPolicy;
use OCA\OpenRegister\Kernel\Contracts\Files\FileSettingRulesInterface;
use OCA\OpenRegister\Kernel\Contracts\Files\PersonDetectionSourcesInterface;
use OCA\OpenRegister\Service\Anonymisation\OfficialsSource;
use OCA\OpenRegister\Service\Anonymisation\PersonRegisterSource;
use OCP\IAppConfig;

/**
 * The person-detection sources and the capacity policy, read from the `fileManagement` blob.
 *
 * Split out of FileSettingsHandler, which keeps reading and writing the blob as a
 * whole; this class only reads the anonymisation part of it, on every call, so a
 * save through the handler is seen at once.
 *
 * @spec openspec/specs/person-aware-detection/spec.md
 */
class PersonDetectionSourcesReader implements PersonDetectionSourcesInterface
{

	/**
	 * Constructor.
	 *
	 * @param IAppConfig                     $appConfig The app config holding the `fileManagement` blob.
	 * @param FileSettingRulesInterface|null $rules     Files' rules for the mask forms; the container always gives them.
	 *
	 * @return void
	 */
	public function __construct(
		protected readonly IAppConfig $appConfig,
		protected readonly ?FileSettingRulesInterface $rules = null,
	) {
	}//end __construct()

	/**
	 * The organisation's capacity policy (REQ-DKP-001): the stored one, else the shipped default.
	 *
	 * @return CapacityPolicy
	 *
	 * @spec openspec/specs/person-aware-detection/spec.md
	 */
	#[\Override]
	public function capacityPolicy(): CapacityPolicy {
		return CapacityPolicy::fromStored(stored: $this->anonymisationForm()->storedAnonymisation()['capacityPolicy'] ?? null);
	}//end capacityPolicy()

	/**
	 * Where the register of officials is read from, or null when none is configured (REQ-DKP-001).
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/person-aware-detection/spec.md
	 */
	#[\Override]
	public function officialsSource(): ?array {
		return OfficialsSource::normalise(value: $this->anonymisationForm()->storedAnonymisation()['officialsSource'] ?? null);
	}//end officialsSource()

	/**
	 * The persons register a person detection is matched against, or null when none is configured (REQ-DKP-003).
	 *
	 * @return array<string, string>|null The source and its purpose.
	 *
	 * @spec openspec/specs/person-aware-detection/spec.md
	 */
	#[\Override]
	public function personRegister(): ?array {
		return PersonRegisterSource::personRegister(value: $this->anonymisationForm()->storedAnonymisation()['personRegister'] ?? null);
	}//end personRegister()

	/**
	 * The confidence a persons register match adds (REQ-DKP-003), default 0.2.
	 *
	 * @return float
	 *
	 * @spec openspec/specs/person-aware-detection/spec.md
	 */
	#[\Override]
	public function personRegisterBoost(): float {
		return PersonRegisterSource::boost(value: $this->anonymisationForm()->storedAnonymisation()['personRegisterBoost'] ?? null);
	}//end personRegisterBoost()

	/**
	 * The street or place register a person detection is checked against, or null when none is configured (REQ-DKP-003).
	 *
	 * @return array<string, string>|null
	 *
	 * @spec openspec/specs/person-aware-detection/spec.md
	 */
	#[\Override]
	public function placeRegister(): ?array {
		return PersonRegisterSource::placeRegister(value: $this->anonymisationForm()->storedAnonymisation()['placeRegister'] ?? null);
	}//end placeRegister()

	/**
	 * The anonymisation part of the stored file settings.
	 *
	 * @return AnonymisationSettingsForm The form over the stored blob.
	 */
	protected function anonymisationForm(): AnonymisationSettingsForm {
		$settings = json_decode($this->appConfig->getValueString(AppIdentity::APP_ID, 'fileManagement', ''), true);
		if (is_array($settings) === false) {
			$settings = [];
		}

		return new AnonymisationSettingsForm(rules: $this->rules, stored: $settings);
	}//end anonymisationForm()
}//end class
