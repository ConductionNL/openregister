<?php
/**
 * PersonDetectionSourcesInterface: where person detection reads its sources from.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Files
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Files;

use OCA\OpenRegister\Kernel\Contracts\CapacityPolicyReaderInterface;

/**
 * The organisation's person-detection sources: the capacity policy, the register
 * of officials, and the persons and place registers a detected name is checked
 * against.
 *
 * A caller that only suggests a person's capacity or matches a name depends on
 * this role, not on the wider RedactionSettingsInterface that extends it.
 *
 * @spec openspec/changes/archive/2026-12-05-detection-knows-the-person/tasks.md#task-1-1
 */
interface PersonDetectionSourcesInterface extends CapacityPolicyReaderInterface {

	/**
	 * Where the register of officials is read from, or null when none is configured (REQ-DKP-001).
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/archive/2026-12-05-detection-knows-the-person/tasks.md#task-1-1
	 */
	public function officialsSource(): ?array;

	/**
	 * The persons register a person detection is matched against, or null when none is configured (REQ-DKP-003).
	 *
	 * @return array<string, string>|null The source and its purpose.
	 *
	 * @spec openspec/changes/archive/2026-12-05-detection-knows-the-person/tasks.md#task-3.1
	 */
	public function personRegister(): ?array;

	/**
	 * The confidence a persons register match adds (REQ-DKP-003).
	 *
	 * @return float
	 *
	 * @spec openspec/changes/archive/2026-12-05-detection-knows-the-person/tasks.md#task-3.1
	 */
	public function personRegisterBoost(): float;

	/**
	 * The street or place register a person detection is checked against, or null when none is configured (REQ-DKP-003).
	 *
	 * @return array<string, string>|null
	 *
	 * @spec openspec/changes/archive/2026-12-05-detection-knows-the-person/tasks.md#task-3.1
	 */
	public function placeRegister(): ?array;
}//end interface
