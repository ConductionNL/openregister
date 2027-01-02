<?php

/**
 * OpenRegister MergeFieldDecisions
 *
 * The per-property choices a merge offers a reviewer (both sides and the
 * proposed value, the engine's own fields left out) and the overrides a
 * decision map makes of them. A map that names a property the merge does not
 * offer, omits one it does, or names a side other than "from" or "into" is
 * refused with a MergeDecisionException.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Merge
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/mdm-merge/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Merge;

use OCA\OpenRegister\Exception\MergeDecisionException;

/**
 * Per-property merge choices and decision-map overrides.
 *
 * @spec openspec/specs/mdm-merge/spec.md#requirement-a-merge-preview-offers-the-choice-per-property-and-execution-applies-the-choice-req-dmd-001
 */
final class MergeFieldDecisions {

	/**
	 * Build the per-property choice a reviewer is offered.
	 *
	 * For every property either object declares a value for, it returns what
	 * each holds and what `SurvivorshipResolver` proposes. The proposal is the
	 * resolver's golden-record value where it produced one, and otherwise the
	 * surviving object's own value — which is exactly what a merge does today,
	 * so the column a reviewer sees marked "proposed" is a true description of
	 * what happens if they approve without changing anything.
	 *
	 * The merge machinery's own fields are excluded. Offering a reviewer a
	 * choice between two `attributeProvenance` blobs, or two values of the
	 * status field the merge is about to overwrite anyway, is noise that makes
	 * the real choices harder to find.
	 *
	 * @param MergePair            $pair         Both objects (their payloads as loaded), the schema
	 *                                           (its `x-openregister-survivorship` block) and the
	 *                                           `x-openregister-merge` block.
	 * @param array<string, mixed> $goldenRecord The resolver's computed record.
	 * @param array<string, mixed> $survivorshipConfig The schema's `x-openregister-survivorship` annotation.
	 *
	 * @return array<string, array{from: mixed, into: mixed, proposed: mixed, proposedFrom: string}>
	 *
	 * @spec openspec/specs/mdm-merge/spec.md#requirement-a-merge-preview-offers-the-choice-per-property-and-execution-applies-the-choice-req-dmd-001
	 */
	public function fieldChoices(MergePair $pair, array $goldenRecord, array $survivorshipConfig): array {
		$fromData = $pair->fromObject->getObject();
		$intoData = $pair->intoObject->getObject();

		$choices = [];
		foreach ($this->offerableProperties(pair: $pair, survivorshipConfig: $survivorshipConfig) as $property) {
			$choices[$property] = self::choiceFor(
				property: $property,
				data: ['from' => $fromData, 'into' => $intoData],
				goldenRecord: $goldenRecord
			);
		}

		return $choices;
	}//end fieldChoices()

	/**
	 * One property's choice: both values and the one proposed, from the resolver when it computed one.
	 *
	 * @param string                                             $property     The property.
	 * @param array{from: array<string, mixed>, into: array<string, mixed>} $data         Both objects' payloads.
	 * @param array<string, mixed>                               $goldenRecord The resolver's computed record.
	 *
	 * @return array{from: mixed, into: mixed, proposed: mixed, proposedFrom: string} The choice.
	 */
	private static function choiceFor(string $property, array $data, array $goldenRecord): array {
		$proposed     = ($data['into'][$property] ?? null);
		$proposedFrom = 'into';
		if (array_key_exists($property, $goldenRecord) === true) {
			$proposed     = $goldenRecord[$property];
			$proposedFrom = 'resolver';
		}

		return [
			'from'         => ($data['from'][$property] ?? null),
			'into'         => ($data['into'][$property] ?? null),
			'proposed'     => $proposed,
			'proposedFrom' => $proposedFrom,
		];
	}//end choiceFor()

	/**
	 * The payload keys of either object a reviewer is offered a choice for, sorted.
	 *
	 * @param MergePair $pair Both objects, the schema and the merge configuration.
	 * @param array<string, mixed> $survivorshipConfig The schema's `x-openregister-survivorship` annotation.
	 *
	 * @return list<string> The offerable properties.
	 */
	private function offerableProperties(MergePair $pair, array $survivorshipConfig): array {
		$excluded = $this->machineryFields(
			config: $pair->config,
			survivorshipConfig: $survivorshipConfig
		);

		$properties = array_unique(
			array_merge(array_keys($pair->fromObject->getObject()), array_keys($pair->intoObject->getObject()))
		);
		sort($properties, SORT_STRING);

		return array_values(
			array_filter($properties, static fn (mixed $property): bool => self::isOfferable(property: $property, excluded: $excluded))
		);

	}//end offerableProperties()

	/**
	 * Whether a reviewer is offered a choice for this payload key.
	 *
	 * @param mixed              $property The payload key.
	 * @param array<int, string> $excluded The merge machinery's own fields.
	 *
	 * @return bool True for a non-empty string key the merge does not own.
	 *
	 * @spec openspec/specs/mdm-merge/spec.md#requirement-a-merge-preview-offers-the-choice-per-property-and-execution-applies-the-choice-req-dmd-001
	 */
	public static function isOfferable(mixed $property, array $excluded): bool {
		return is_string($property) === true && $property !== '' && in_array($property, $excluded, true) === false;
	}//end isOfferable()

	/**
	 * The payload keys the merge owns and a reviewer is therefore not offered.
	 *
	 * @param array<string, mixed> $config The `x-openregister-merge` block.
	 * @param array<string, mixed> $survivorshipConfig The `x-openregister-survivorship` block.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/mdm-merge/spec.md#requirement-a-merge-preview-offers-the-choice-per-property-and-execution-applies-the-choice-req-dmd-001
	 */
	private function machineryFields(array $config, array $survivorshipConfig): array {
		return array_values(
			array_unique(
				array_filter(
					self::machineryCandidates(config: $config, survivorshipConfig: $survivorshipConfig),
					static fn (string $field): bool => ($field !== '')
				)
			)
		);
	}//end machineryFields()

	/**
	 * Every field the engine writes, as configured; an unconfigured one is ''.
	 *
	 * @param array<string, mixed> $config             The `x-openregister-merge` block.
	 * @param array<string, mixed> $survivorshipConfig The `x-openregister-survivorship` block.
	 *
	 * @return array<int, string> The fields, possibly repeated or empty.
	 */
	private static function machineryCandidates(array $config, array $survivorshipConfig): array {
		return [
			// IDENTITY IS NOT A CHOICE, and this is not theoretical:
			// `ObjectEntity::getObject()` prepends `id => uuid` to
			// EVERY payload it returns, so without this the preview
			// asked a reviewer which record's identity should
			// survive, and every decision map that sensibly ignored
			// the question was refused as incomplete. The survivor's
			// identity is decided by which object is `into`.
			'id',
			'uuid',
			'@self',
			(string)($config['statusField'] ?? MergeService::DEFAULT_STATUS_FIELD),
			(string)($config['sourceLinkField'] ?? ''),
			(string)($survivorshipConfig['sourceLinkField'] ?? ''),
			(string)($survivorshipConfig['goldenRecordField'] ?? 'goldenRecord'),
			(string)($survivorshipConfig['provenanceField'] ?? 'attributeProvenance'),
		];
	}//end machineryCandidates()

	/**
	 * Refuse a decision map that does not describe the preview it claims to
	 * approve.
	 *
	 * A map that names a property the preview never offered, or omits one it
	 * did, is refused with 422 naming the properties, and nothing is written.
	 * That strictness is the feature: a screen that showed a reviewer five
	 * properties and then wrote a sixth they never saw is worse than no screen
	 * at all, and the only way to know the two agreed is to insist that they
	 * describe the same set.
	 *
	 * @param array<string, array<string, mixed>> $choices  The preview's per-property offer.
	 * @param MergeDecision                       $decision The reviewer's map, author and reason.
	 *
	 * @return void
	 *
	 * @throws MergeDecisionException When the map and the preview disagree.
	 *
	 * @spec openspec/specs/mdm-merge/spec.md#requirement-a-merge-preview-offers-the-choice-per-property-and-execution-applies-the-choice-req-dmd-001
	 */
	private function refuseMismatchedDecisions(array $choices, MergeDecision $decision): void {
		self::refuseProperties(
			properties: array_values(array_diff(array_keys($decision->decisions), array_keys($choices))),
			problem: 'The decision map names properties this merge does not offer: '
		);
		self::refuseProperties(
			properties: array_values(array_diff(array_keys($choices), array_keys($decision->decisions))),
			problem: 'The decision map omits properties this merge offers: '
		);
	}//end refuseMismatchedDecisions()

	/**
	 * Refuse the decision map when it disagrees with the preview on any property, naming them sorted.
	 *
	 * @param array<int, string> $properties The properties it disagrees on.
	 * @param string             $problem    The message, up to the list of properties.
	 *
	 * @return void
	 *
	 * @throws MergeDecisionException When there is any such property.
	 */
	private static function refuseProperties(array $properties, string $problem): void {
		if (count($properties) === 0) {
			return;
		}

		sort($properties, SORT_STRING);
		throw new MergeDecisionException(
			message: $problem . implode(', ', $properties) . '.',
			properties: $properties
		);
	}//end refuseProperties()

	/**
	 * Turn a decision map that describes the preview into resolver overrides.
	 *
	 * @param array<string, array<string, mixed>> $choices  The preview's per-property offer.
	 * @param MergeDecision                       $decision The reviewer's map (property => 'from' | 'into'),
	 *                                                      recorded with its author and rationale.
	 *
	 * @return array<string, array{value: mixed, overriddenBy: string, rationale: string}> Resolver overrides.
	 *
	 * @throws MergeDecisionException When the map and the preview disagree, or a decision names neither side.
	 *
	 * @spec openspec/specs/mdm-merge/spec.md#requirement-a-merge-preview-offers-the-choice-per-property-and-execution-applies-the-choice-req-dmd-001
	 */
	public function overridesFromDecisions(array $choices, MergeDecision $decision): array {
		$this->refuseMismatchedDecisions(choices: $choices, decision: $decision);
		self::refuseUnnamedSides(decision: $decision);

		$overrides = [];
		foreach ($decision->decisions as $property => $side) {
			$overrides[(string)$property] = [
				'value' => $choices[$property][$side],
				'overriddenBy' => $decision->decidedBy,
				'rationale' => $decision->reason,
			];
		}

		return $overrides;
	}//end overridesFromDecisions()

	/**
	 * Refuse a decision map in which a property names neither "from" nor "into".
	 *
	 * @param MergeDecision $decision The reviewer's map.
	 *
	 * @return void
	 *
	 * @throws MergeDecisionException Naming every such property, sorted.
	 */
	private static function refuseUnnamedSides(MergeDecision $decision): void {
		$unnamed = array_filter($decision->decisions, static fn (mixed $side): bool => in_array($side, ['from', 'into'], true) === false);
		$invalid = array_map('strval', array_keys($unnamed));
		if ($invalid === []) {
			return;
		}

		sort($invalid, SORT_STRING);
		throw new MergeDecisionException(
			message: 'A decision must name "from" or "into"; these did not: ' . implode(', ', $invalid) . '.',
			properties: $invalid
		);

	}//end refuseUnnamedSides()
}//end class
