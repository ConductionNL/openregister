<?php

/**
 * Previews and shapes the result of resetting one descriptor part to its shipped baseline.
 *
 * Split out of {@see ShippedConfigurationGuard}: the guard keeps the baseline
 * reads, the merge and the audit writes; this class holds the pure reset-preview
 * logic, which needs no collaborators.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ShippedBaseline
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/schema-import/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ShippedBaseline;

/**
 * Pure reset-preview logic for one descriptor part.
 *
 * @spec openspec/specs/schema-import/spec.md
 */
class PartResetPreview {

	/**
	 * Preview resetting one part of a live descriptor back to its shipped baseline.
	 *
	 * @param ResetRequest         $request The schema, live definition and part path.
	 * @param array<string, mixed> $shipped The recorded shipped definition.
	 *
	 * @return array<string, mixed> The preview: applicable, reason, from, to, definition.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function preview(ResetRequest $request, array $shipped): array {
		$parts = new DescriptorParts();
		$flat  = $this->flatShippedAndLive(parts: $parts, shipped: $shipped, live: $request->live);

		return ($this->resetRefusal(request: $request, flat: $flat) ?? $this->resetPreview(path: $request->path, flat: $flat, parts: $parts));
	}//end preview()

	/**
	 * The shipped definition (seeded with the guarded annotations) and the live one, each flattened into parts.
	 *
	 * @param DescriptorParts      $parts   The flattener.
	 * @param array<string, mixed> $shipped The recorded shipped definition.
	 * @param array<string, mixed> $live    The live definition.
	 *
	 * @return array{shipped: array<string, mixed>, live: array<string, mixed>} The flattened parts.
	 */
	private function flatShippedAndLive(DescriptorParts $parts, array $shipped, array $live): array {
		return [
			'shipped' => $parts->flatten(descriptor: (new GuardedAnnotations())->seededBaseline(baseline: $shipped, live: $live)),
			'live' => $parts->flatten(descriptor: $live),
		];
	}//end flatShippedAndLive()
	/**
	 * Why one part cannot be reset, or null when it can.
	 *
	 * Both answers carry `applicable: false` AND a reason. A reset that simply
	 * did nothing would look from the outside exactly like one that worked.
	 *
	 * @param ResetRequest                            $request The schema, what it runs and the part to reset.
	 * @param array<string, array<string|int, mixed>> $flat    The flattened shipped and live parts.
	 *
	 * @return array{applicable: bool, reason: string, from: mixed, to: mixed, definition: array<string, mixed>}|null The refusal, or null.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	private function resetRefusal(ResetRequest $request, array $flat): ?array {
		return ($this->unknownPartRefusal(request: $request, flat: $flat) ?? $this->unchangedPartRefusal(request: $request, flat: $flat));
	}//end resetRefusal()
	/**
	 * The refusal when the part is in neither the shipped baseline nor the live definition, or null.
	 *
	 * @param ResetRequest                            $request The part to reset and the live definition.
	 * @param array<string, array<string|int, mixed>> $flat    The flattened shipped and live parts.
	 *
	 * @return array{applicable: bool, reason: string, from: mixed, to: mixed, definition: array<string, mixed>}|null The refusal, or null.
	 */
	private function unknownPartRefusal(ResetRequest $request, array $flat): ?array {
		$path = $request->path;
		if (array_key_exists($path, $flat['shipped']) === true || array_key_exists($path, $flat['live']) === true) {
			return null;
		}

		return [
			'applicable' => false,
			'reason' => sprintf('"%s" is in neither the shipped baseline nor the live definition', $path),
			'from' => null,
			'to' => null,
			'definition' => $request->live,
		];
	}//end unknownPartRefusal()
	/**
	 * The refusal when the live part already matches what was shipped, or null.
	 *
	 * @param ResetRequest                            $request The part to reset and the live definition.
	 * @param array<string, array<string|int, mixed>> $flat    The flattened shipped and live parts.
	 *
	 * @return array{applicable: bool, reason: string, from: mixed, to: mixed, definition: array<string, mixed>}|null The refusal, or null.
	 */
	private function unchangedPartRefusal(ResetRequest $request, array $flat): ?array {
		$path = $request->path;
		if (array_key_exists($path, $flat['shipped']) === false || array_key_exists($path, $flat['live']) === false
			|| (new DescriptorParts())->same(a: $flat['shipped'][$path], b: $flat['live'][$path]) === false
		) {
			return null;
		}

		return [
			'applicable' => false,
			'reason' => sprintf('"%s" already matches what was shipped', $path),
			'from' => $flat['live'][$path],
			'to' => $flat['shipped'][$path],
			'definition' => $request->live,
		];
	}//end unchangedPartRefusal()
	/**
	 * What resetting one part would change it from, and to.
	 *
	 * @param string                                  $path  The part to reset.
	 * @param array<string, array<string|int, mixed>> $flat  The flattened shipped and live parts.
	 * @param DescriptorParts                         $parts The flattener, reused for the round trip.
	 *
	 * @return array{applicable: bool, reason: string, from: mixed, to: mixed, definition: array<string, mixed>} The preview.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	private function resetPreview(string $path, array $flat, DescriptorParts $parts): array {
		// A part that is absent reads as null, exactly as a part present with a null value.
		return [
			'applicable' => true,
			'reason' => '',
			'from' => ($flat['live'][$path] ?? null),
			'to' => ($flat['shipped'][$path] ?? null),
			'definition' => $parts->unflatten(parts: $this->partsAfterReset(path: $path, flat: $flat)),
		];
	}//end resetPreview()
	/**
	 * The live parts with one part put back to what was shipped.
	 *
	 * @param string                                  $path The part to reset.
	 * @param array<string, array<string|int, mixed>> $flat The flattened shipped and live parts.
	 *
	 * @return array<string|int, mixed> The parts after the reset.
	 */
	private function partsAfterReset(string $path, array $flat): array {
		$next = $flat['live'];
		if (array_key_exists($path, $flat['shipped']) === false) {
			// The part was added locally and was never shipped, so going back
			// to the baseline means removing it.
			unset($next[$path]);
			return $next;
		}

		$next[$path] = $flat['shipped'][$path];
		return $next;
	}//end partsAfterReset()
	/**
	 * The outcome of a reset asked for without a signed-in actor.
	 *
	 * @param array<string, mixed> $live What the instance runs, left as it is.
	 *
	 * @return array{applied: bool, reason: string, from: mixed, to: mixed, definition: array<string, mixed>}
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function refusedWithoutActor(array $live): array {
		return [
			'applied' => false,
			'reason' => 'a reset needs an actor, and there is no session; it is never done by an unattended path',
			'from' => null,
			'to' => null,
			'definition' => $live,
		];
	}//end refusedWithoutActor()
	/**
	 * The outcome of a reset whose preview is not applicable, carrying the preview's reason.
	 *
	 * @param array<string, mixed> $preview The preview of the reset.
	 * @param array<string, mixed> $live    What the instance runs, left as it is.
	 *
	 * @return array{applied: bool, reason: string, from: mixed, to: mixed, definition: array<string, mixed>}
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function refusedReset(array $preview, array $live): array {
		return [
			'applied' => false,
			'reason' => $preview['reason'],
			'from' => $preview['from'],
			'to' => $preview['to'],
			'definition' => $live,
		];
	}//end refusedReset()
	/**
	 * The outcome of an applied reset: the preview's change and its reset definition.
	 *
	 * @param array<string, mixed> $preview The applicable preview of the reset.
	 *
	 * @return array{applied: bool, reason: string, from: mixed, to: mixed, definition: array<string, mixed>}
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function appliedReset(array $preview): array {
		return [
			'applied' => true,
			'reason' => '',
			'from' => $preview['from'],
			'to' => $preview['to'],
			'definition' => $preview['definition'],
		];
	}//end appliedReset()
}//end class
