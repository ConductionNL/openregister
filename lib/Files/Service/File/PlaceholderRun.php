<?php

/**
 * PlaceholderRun
 *
 * The placeholders one anonymisation run puts in a document, and the map from
 * entity id to the placeholder it got.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File;

use Closure;

/**
 * Builds the substitution map of a run and remembers the placeholder of each entity.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/pii-entity-detection/spec.md
 */
class PlaceholderRun {

	/**
	 * The exact placeholder emitted for each global entity id, in this run.
	 *
	 * Keys are int|string: entity ids are canonical numeric strings, which PHP coerces to int array keys.
	 *
	 * @var array<int|string, string>
	 */
	private array $map = [];

	/**
	 * Constructor.
	 *
	 * @param Closure $localize Localises an entity type label to the acting user's language: fn (string): string.
	 */
	public function __construct(
		private readonly Closure $localize,
	) {
	}//end __construct()

	/**
	 * The placeholder emitted for each global entity id so far.
	 *
	 * @return array<int|string, string>
	 *
	 * @spec openspec/specs/pii-entity-detection/spec.md
	 */
	public function map(): array {
		return $this->map;
	}//end map()

	/**
	 * Remember the placeholder emitted for an entity.
	 *
	 * @param string $id          The global entity id.
	 * @param string $placeholder The placeholder emitted for it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pii-entity-detection/spec.md
	 */
	public function record(string $id, string $placeholder): void {
		$this->map[$id] = $placeholder;
	}//end record()

	/**
	 * The replacement map of an anonymisation: trimmed entity text to its
	 * placeholder, longest needle first.
	 *
	 * Empty and skipped values are left out. The needle is the trimmed text,
	 * because recognisers capture spans with surrounding whitespace the
	 * document never contains verbatim. Longest-first ordering keeps a short
	 * needle ("Amsterdam") from rewriting a longer one ("gemeente Amsterdam")
	 * before it matches; equal lengths tie-break bytewise so a re-run is
	 * identical. The comparator is untyped because PHP turns numeric needles
	 * ("2026", a BSN) into int keys.
	 *
	 * @param array<int, array{text?: string, entityType?: string, key?: string}> $entities The detected entities.
	 * @param PlaceholderLookup                                                   $lookup   Skips, entity rows and numbering.
	 *
	 * @return array<string, string> Needle to placeholder.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 * @spec openspec/specs/pii-entity-detection/spec.md
	 */
	public function replacementsFor(array $entities, PlaceholderLookup $lookup): array {
		$replacements = [];
		foreach ($entities as $entity) {
			$originalText = $entity['text'] ?? '';
			if (empty($originalText) === true || $lookup->isSkipped(text: $originalText) === true) {
				continue;
			}

			$needle = trim($originalText);
			if ($needle === '') {
				continue;
			}

			$replacements[$needle] = $this->placeholderFor(entity: $entity, lookup: $lookup);
		}

		return $this->longestFirst(replacements: $replacements);
	}//end replacementsFor()

	/**
	 * A replacement map ordered longest needle first, equal lengths bytewise.
	 *
	 * The comparator is untyped because PHP turns numeric needles ("2026", a BSN) into int keys.
	 *
	 * @param array<string, string> $replacements Needle to placeholder.
	 *
	 * @return array<string, string> The same map, longest needle first.
	 */
	private function longestFirst(array $replacements): array {
		uksort(
			$replacements,
			static function ($left, $right): int {
				$left = (string)$left;
				$right = (string)$right;
				return [mb_strlen($right), $left] <=> [mb_strlen($left), $right];
			}
		);

		return $replacements;
	}//end longestFirst()

	/**
	 * The placeholder for one entity, its TYPE label localised (Decision 6).
	 *
	 * An entity with a stable row on the file gets its scope-local number,
	 * recorded in the placeholder map against the global entity id; any other
	 * entity gets its key, or a random UUID prefix when it has none. The
	 * relation's exception grounds follow the number (`[PERSOON: 3; 5.1.2e]`),
	 * and a mask form set for the entity type replaces the placeholder with
	 * the masked value, its grounds after it in brackets.
	 *
	 * @param array{text?: string, entityType?: string, key?: string} $entity The entity.
	 * @param PlaceholderLookup                                       $lookup Entity rows, numbering, grounds and mask forms.
	 *
	 * @return string The placeholder, e.g. `[PERSOON: 3]`, or the masked value.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md#requirement-a-detection-may-be-masked-in-part-with-the-form-set-per-entity-type-req-pis-010
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md#requirement-the-placeholder-carries-the-exception-ground-where-it-applies-req-pis-011
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) MaskForm is a stateless helper over its arguments; there is nothing to inject. PlaceholderText
	 * is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function placeholderFor(array $entity, PlaceholderLookup $lookup): string {
		// A mask form set for the type replaces the placeholder (REQ-PIS-010);
		// a mask that would show too much yields null and the placeholder stays.
		return $this->maskedPlaceholder(entity: $entity, lookup: $lookup) ?? $this->numberedPlaceholder(entity: $entity, lookup: $lookup);
	}//end placeholderFor()

	/**
	 * The masked value of an entity, its grounds after it, when a mask form is set for its type.
	 *
	 * @param array{text?: string, entityType?: string, key?: string} $entity The entity.
	 * @param PlaceholderLookup                                       $lookup Entity rows, grounds and mask forms.
	 *
	 * @return string|null The masked value; null when no mask form applies or it would show too much.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) MaskForm and PlaceholderText are stateless helpers over their arguments; there is nothing to inject.
	 */
	private function maskedPlaceholder(array $entity, PlaceholderLookup $lookup): ?string {
		$text   = ($entity['text'] ?? '');
		$masked = MaskForm::apply(value: trim((string) $text), form: $lookup->maskFormFor(entityType: (string) ($entity['entityType'] ?? 'UNKNOWN')));
		if ($masked === null) {
			return null;
		}

		$emitted = PlaceholderText::masked(masked: $masked, grounds: $lookup->groundsFor(text: $text));
		$row     = $lookup->rowFor(text: $text);
		if ($row !== null) {
			$this->map[(string)$row['id']] = $emitted;
		}

		return $emitted;
	}//end maskedPlaceholder()

	/**
	 * The numbered placeholder of an entity, e.g. `[PERSOON: 3]`, its grounds after it.
	 *
	 * @param array{text?: string, entityType?: string, key?: string} $entity The entity.
	 * @param PlaceholderLookup                                       $lookup Entity rows, numbering and grounds.
	 *
	 * @return string The placeholder.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) PlaceholderText is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function numberedPlaceholder(array $entity, PlaceholderLookup $lookup): string {
		$localizedType = ($this->localize)($entity['entityType'] ?? 'UNKNOWN');
		$text = ($entity['text'] ?? '');
		$grounds = $lookup->groundsFor(text: $text);
		$row = $lookup->rowFor(text: $text);
		if ($row === null) {
			return PlaceholderText::placeholder(label: $localizedType, number: $this->unnumberedKey(entity: $entity), grounds: $grounds);
		}

		$number      = (string) $lookup->translator->translate(entityId: $row['id']);
		$placeholder = PlaceholderText::placeholder(label: $localizedType, number: $number, grounds: $grounds);
		$this->map[(string)$row['id']] = $placeholder;

		return $placeholder;
	}//end numberedPlaceholder()

	/**
	 * What stands in for the number of an entity without a stored row: its key, else a random short id.
	 *
	 * @param array{text?: string, entityType?: string, key?: string} $entity The entity.
	 *
	 * @return string The key.
	 */
	private function unnumberedKey(array $entity): string {
		return (string) ($entity['key'] ?? substr(\Symfony\Component\Uid\Uuid::v4()->toRfc4122(), 0, 8));
	}//end unnumberedKey()

}//end class
