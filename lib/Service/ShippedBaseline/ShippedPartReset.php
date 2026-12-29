<?php

/**
 * ShippedPartReset: previewing and applying a reset of one schema part to its shipped baseline.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ShippedBaseline
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ShippedBaseline;

/**
 * The reset rules of the shipped-configuration guard: what resetting one part
 * would change, and the reset itself as a recorded act that needs an actor.
 *
 * @spec openspec/specs/schema-import/spec.md
 */
class ShippedPartReset {

	/**
	 * Constructor.
	 *
	 * @param ShippedBaselineStore $baselines  Where the shipped definitions are kept.
	 * @param DivergenceComparator $comparator Whether a baseline is recorded.
	 * @param ShippedAuditTrail    $trail      Who acts, and the trail a reset goes on.
	 */
	public function __construct(
		private readonly ShippedBaselineStore $baselines,
		private readonly DivergenceComparator $comparator,
		private readonly ShippedAuditTrail $trail,
	) {
	}//end __construct()

	/**
	 * What resetting one part to the shipped baseline would change.
	 *
	 * Reads nothing back into the schema: a reset shows its effect before it is
	 * confirmed, which is the spec's second scenario, and a preview that wrote
	 * would make the confirmation decorative.
	 *
	 * @param ResetRequest $request The schema, what it runs and the part to reset.
	 *
	 * @return array{applicable: bool, reason: string, from: mixed, to: mixed, definition: array<string, mixed>} The preview.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function previewPartReset(ResetRequest $request): array {
		$baseline = $this->baselines->read(subject: $this->baselines->schemaSubject(slug: $request->slug));

		if ($this->comparator->hasBaseline(baseline: ($baseline['definition'] ?? null)) === false) {
			return [
				'applicable' => false,
				'reason' => 'no shipped baseline is recorded for this schema, so there is nothing to go back to',
				'from' => null,
				'to' => null,
				'definition' => $request->live,
			];
		}

		$parts = new DescriptorParts();
		$flat  = self::flatShippedAndLive(parts: $parts, shipped: $baseline['definition'], live: $request->live);

		return ($this->resetRefusal(request: $request, flat: $flat) ?? $this->resetPreview(path: $request->path, flat: $flat, parts: $parts));
	}//end previewPartReset()

	/**
	 * The shipped definition (seeded with the guarded annotations) and the live one, each flattened into parts.
	 *
	 * @param DescriptorParts      $parts   The flattener.
	 * @param array<string, mixed> $shipped The recorded shipped definition.
	 * @param array<string, mixed> $live    The live definition.
	 *
	 * @return array{shipped: array<string, mixed>, live: array<string, mixed>} The flattened parts.
	 */
	private static function flatShippedAndLive(DescriptorParts $parts, array $shipped, array $live): array {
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
		return (self::unknownPartRefusal(request: $request, flat: $flat) ?? self::unchangedPartRefusal(request: $request, flat: $flat));
	}//end resetRefusal()

	/**
	 * The refusal when the part is in neither the shipped baseline nor the live definition, or null.
	 *
	 * @param ResetRequest                            $request The part to reset and the live definition.
	 * @param array<string, array<string|int, mixed>> $flat    The flattened shipped and live parts.
	 *
	 * @return array{applicable: bool, reason: string, from: mixed, to: mixed, definition: array<string, mixed>}|null The refusal, or null.
	 */
	private static function unknownPartRefusal(ResetRequest $request, array $flat): ?array {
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
	private static function unchangedPartRefusal(ResetRequest $request, array $flat): ?array {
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
			'definition' => $parts->unflatten(parts: self::partsAfterReset(path: $path, flat: $flat)),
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
	private static function partsAfterReset(string $path, array $flat): array {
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
	 * Reset one part to the shipped baseline, as a recorded act.
	 *
	 * 🔴 IT REFUSES WITHOUT AN ACTOR. A reset is a deliberate decision with
	 * consequences for stored objects (D-4), so it is not something a repair
	 * step or any unattended path does because it found a difference. No
	 * session means no actor means no reset, and the refusal says which.
	 *
	 * `$record: false` leaves the audit row to the caller, which writes it with
	 * recordPartReset() once the reset definition is stored. Recorded here, a write
	 * that then fails leaves a trail naming a reset the instance never ran.
	 *
	 * @param string               $slug   The schema slug.
	 * @param array<string, mixed> $live   What the instance runs.
	 * @param string               $path   The part to reset.
	 * @param bool                 $record False leaves the audit row to the caller.
	 *
	 * @return array{applied: bool, reason: string, from: mixed, to: mixed, definition: array<string, mixed>} The outcome.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The default keeps every existing caller unchanged.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function resetToBaseline(string $slug, array $live, string $path, bool $record = true): array {
		if ($this->trail->hasActor() === false) {
			return self::refusedWithoutActor(live: $live);
		}

		$preview = $this->previewPartReset(request: new ResetRequest(slug: $slug, live: $live, path: $path));
		if ($preview['applicable'] === false) {
			return self::refusedReset(preview: $preview, live: $live);
		}

		if ($record === true) {
			$this->recordPartReset(slug: $slug, reset: new PartReset(path: $path, from: $preview['from'], to: $preview['to']));
		}

		return self::appliedReset(preview: $preview);
	}//end resetToBaseline()

	/**
	 * The outcome of a reset asked for without a signed-in actor.
	 *
	 * @param array<string, mixed> $live What the instance runs, left as it is.
	 *
	 * @return array{applied: bool, reason: string, from: mixed, to: mixed, definition: array<string, mixed>}
	 */
	private static function refusedWithoutActor(array $live): array {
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
	 */
	private static function refusedReset(array $preview, array $live): array {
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
	 */
	private static function appliedReset(array $preview): array {
		return [
			'applied' => true,
			'reason' => '',
			'from' => $preview['from'],
			'to' => $preview['to'],
			'definition' => $preview['definition'],
		];
	}//end appliedReset()

	/**
	 * Put a reset on the trail: who, which schema, which part, from what, to what.
	 *
	 * @param string    $slug  The schema slug.
	 * @param PartReset $reset The part that was reset, from what and to what.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function recordPartReset(string $slug, PartReset $reset): void {
		$this->trail->recordPartReset(slug: $slug, reset: $reset);
	}//end recordPartReset()
}//end class
