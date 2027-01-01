<?php

/**
 * ProfileGrounds: the chosen profile's ground per entity type, written into detections.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\RedactionPolicy
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/redaction-policy/spec.md#REQ-RPD-005
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\RedactionPolicy;

use OCA\OpenRegister\Kernel\Contracts\DetectionGroundsInterface;

/**
 * Fills the `bases` of a detection no rule and no pattern grounded from the
 * `basesByEntityType` of the profile the call chooses.
 *
 * A detection a rule or a pattern already grounded keeps that ground. A
 * profile that cannot be chosen (an unknown name) grounds nothing; the
 * anonymise run refuses it. A BSN and an SSN are one type.
 *
 * @spec openspec/specs/redaction-policy/spec.md#REQ-RPD-005
 */
final class ProfileGrounds implements DetectionGroundsInterface {

	/**
	 * Constructor.
	 *
	 * @param RedactionProfileSourceInterface $profiles Reads the redactionProfile objects.
	 * @param ProfileResolver                 $resolver Chooses the profile of the call.
	 */
	public function __construct(
		private readonly RedactionProfileSourceInterface $profiles,
		private readonly ProfileResolver $resolver,
	) {
	}//end __construct()

	/**
	 * The detections, `bases` set where the chosen profile grounds an ungrounded one.
	 *
	 * @param array<int, array<string, mixed>> $detected      The detections with their matches.
	 * @param array<string, mixed>             $policyContext The call's `policyContext`.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/redaction-policy/spec.md#REQ-RPD-005
	 */
	#[\Override]
	public function fill(array $detected, array $policyContext): array {
		$grounds = $this->groundsOf(policyContext: $policyContext);
		if ($grounds === []) {
			return $detected;
		}

		foreach ($detected as $position => $detection) {
			$bases = $grounds[self::typeOf(type: (string) ($detection['type'] ?? ''))] ?? [];
			if ($bases !== [] && self::isGrounded(detection: $detection) === false) {
				$detected[$position]['bases'] = $bases;
			}
		}

		return $detected;
	}//end fill()

	/**
	 * Whether a rule's match or a pattern already grounded the detection.
	 *
	 * @param array<string, mixed> $detection The detection.
	 *
	 * @return bool
	 */
	private static function isGrounded(array $detection): bool {
		return empty($detection['policyMatch']['bases'] ?? []) === false || empty($detection['bases'] ?? []) === false;
	}//end isGrounded()

	/**
	 * The chosen profile's grounds by entity type; empty when none can be chosen.
	 *
	 * @param array<string, mixed> $policyContext The call's `policyContext`.
	 *
	 * @return array<string, array<int, string>>
	 */
	private function groundsOf(array $policyContext): array {
		try {
			$chosen = $this->resolver->resolve(profiles: $this->profiles->redactionProfileObjects(), policyContext: $policyContext);
		} catch (\InvalidArgumentException) {
			return [];
		}

		return self::byType(map: (array) ($chosen['profile']['basesByEntityType'] ?? []));
	}//end groundsOf()

	/**
	 * A profile's `basesByEntityType` keyed by normalised type, without empty lists.
	 *
	 * @param array<string, mixed> $map The profile's map.
	 *
	 * @return array<string, array<int, string>>
	 */
	private static function byType(array $map): array {
		$grounds = [];
		foreach ($map as $type => $bases) {
			$bases = array_values(array_filter((array) $bases, 'is_string'));
			if ($bases !== []) {
				$grounds[self::typeOf(type: (string) $type)] = $bases;
			}
		}

		return $grounds;
	}//end byType()

	/**
	 * An entity type as the grounds key it: upper-case, an SSN and a BSN one type.
	 *
	 * @param string $type The entity type.
	 *
	 * @return string
	 */
	private static function typeOf(string $type): string {
		$type = strtoupper(trim($type));
		if ($type === 'SSN') {
			return 'BSN';
		}

		return $type;
	}//end typeOf()
}//end class
