<?php

/**
 * PersonCapacity
 *
 * The capacity suggestion for a person a reviewer marks by hand, read from the
 * same policy and officials source as detection (REQ-DKP-001).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Anonymisation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/person-aware-detection/spec.md#requirement-a-detected-person-gets-a-capacity-suggestion-with-its-source-req-dkp-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Anonymisation;

use OCA\OpenRegister\Kernel\Contracts\CapacityPolicy;
use OCA\OpenRegister\Kernel\Contracts\Files\PersonDetectionSourcesInterface;

/**
 * Reads the policy and the officials once, then suggests per occurrence.
 *
 * @spec openspec/specs/person-aware-detection/spec.md#requirement-a-detected-person-gets-a-capacity-suggestion-with-its-source-req-dkp-001
 */
class PersonCapacity {
	/**
	 * Constructor.
	 *
	 * @param PersonDetectionSourcesInterface|null $fileSettings The capacity policy and officials source.
	 * @param OfficialsDirectory|null         $officials    The register of officials.
	 */
	public function __construct(
		private readonly ?PersonDetectionSourcesInterface $fileSettings=null,
		private readonly ?OfficialsDirectory $officials=null,
	) {
	}//end __construct()

	/**
	 * A suggester bound to the current policy and officials, for one batch of occurrences of one name.
	 *
	 * @return callable(string $name, string $context): array{capacity: string, capacitySource: string}
	 *
	 * @spec openspec/specs/person-aware-detection/spec.md#requirement-a-suggestion-is-confirmed-by-a-person-and-the-applied-capacity-is-recorded-req-dkp-002
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) The shipped default policy, as detection reads it.
	 */
	public function forBatch(): callable {
		$policy = CapacityPolicy::fromStored(stored: null);
		$source = null;
		if ($this->fileSettings !== null) {
			$policy = $this->fileSettings->capacityPolicy();
			$source = $this->fileSettings->officialsSource();
		}

		$officials = $this->officialsFrom(source: $source);

		$suggester = new CapacitySuggester();
		return static function (string $name, string $context) use ($suggester, $officials, $policy): array {
			$suggestion = $suggester->suggest(name: $name, context: $context, officials: $officials, policy: $policy);
			return ['capacity' => $suggestion['capacity'], 'capacitySource' => $suggestion['capacitySource']];
		};
	}//end forBatch()

	/**
	 * The officials the directory lists for a source, none when there is no directory.
	 *
	 * @param array<string, mixed>|null $source The officials source the file settings name.
	 *
	 * @return list<array{name: string, capacity: string}> The officials.
	 */
	private function officialsFrom(?array $source): array {
		if ($this->officials === null) {
			return [];
		}

		return $this->officials->officials(source: $source);
	}//end officialsFrom()
}//end class
