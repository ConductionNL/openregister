<?php

/**
 * OpenRegister PolicyLayers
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\RedactionPolicy;

use OCA\OpenRegister\Kernel\Contracts\BasePatternSetInterface;

/**
 * Says what the detection policy is built from: the shipped base layer and the
 * organisation's own layer.
 *
 * The base layer is the shipped pattern set (NlPatternSet, with its version
 * and change day, through {@see BasePatternSetInterface}) plus the `base`
 * term rules and patterns the repair step writes. The local layer is what the organisation added, and the base
 * rules its overrides switch off.
 *
 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#requirement-detection-rules-come-in-a-shipped-base-layer-and-an-organisation-layer-req-rpd-003
 */
final class PolicyLayers {

	/**
	 * Constructor.
	 *
	 * @param TermRuleSourceInterface         $termRules  The termRule objects.
	 * @param DetectionPatternSourceInterface $patterns   The detectionPattern objects.
	 * @param BasePatternSetInterface         $patternSet The shipped pattern set.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly TermRuleSourceInterface $termRules,
		private readonly DetectionPatternSourceInterface $patterns,
		private readonly BasePatternSetInterface $patternSet,
	) {
	}//end __construct()

	/**
	 * The two layers, counted.
	 *
	 * @return array{base: array<string, mixed>, local: array<string, mixed>}
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#requirement-detection-rules-come-in-a-shipped-base-layer-and-an-organisation-layer-req-rpd-003
	 */
	public function report(): array {
		$rules    = self::split(objects: $this->termRules->termRuleObjects());
		$patterns = self::split(objects: $this->patterns->detectionPatternObjects());

		return [
			'base'  => $this->baseLayer(rules: $rules['base'], patterns: $patterns['base']),
			'local' => self::localLayer(rules: $rules['local'], patterns: $patterns['local']),
		];
	}//end report()

	/**
	 * The shipped base layer: its pattern set and how many rules and patterns it holds.
	 *
	 * @param array<int, mixed> $rules    The base term rules.
	 * @param array<int, mixed> $patterns The base detection patterns.
	 *
	 * @return array{patternSet: mixed, termRules: int, patterns: int} The base layer.
	 */
	private function baseLayer(array $rules, array $patterns): array {
		return [
			'patternSet' => $this->patternSet->basePatternSet(),
			'termRules'  => count($rules),
			'patterns'   => count($patterns),
		];
	}//end baseLayer()

	/**
	 * The local layer: how many rules and patterns it adds and which it switched off.
	 *
	 * @param array<int, mixed> $rules    The local term rules.
	 * @param array<int, mixed> $patterns The local detection patterns.
	 *
	 * @return array{termRules: int, patterns: int, switchedOff: mixed} The local layer.
	 */
	private static function localLayer(array $rules, array $patterns): array {
		return [
			'termRules'   => count($rules),
			'patterns'    => count($patterns),
			'switchedOff' => self::switchedOff(local: array_merge($rules, $patterns)),
		];
	}//end localLayer()

	/**
	 * The objects split by layer; an object without one counts as local.
	 *
	 * @param array<int, array<string, mixed>> $objects The policy objects.
	 *
	 * @return array{base: array<int, array<string, mixed>>, local: array<int, array<string, mixed>>}
	 */
	private static function split(array $objects): array {
		$layers = ['base' => [], 'local' => []];
		foreach ($objects as $object) {
			$layer = 'local';
			if (($object['layer'] ?? 'local') === 'base') {
				$layer = 'base';
			}

			$layers[$layer][] = $object;
		}

		return $layers;
	}//end split()

	/**
	 * The base slugs a local override switches off (`overrides` set, `active` false).
	 *
	 * @param array<int, array<string, mixed>> $local The local objects.
	 *
	 * @return array<int, string>
	 */
	private static function switchedOff(array $local): array {
		$slugs = [];
		foreach ($local as $object) {
			$overrides = (string) ($object['overrides'] ?? '');
			if ($overrides !== '' && ($object['active'] ?? true) === false) {
				$slugs[] = $overrides;
			}
		}

		$slugs = array_values(array_unique($slugs));
		sort($slugs);

		return $slugs;
	}//end switchedOff()
}//end class
