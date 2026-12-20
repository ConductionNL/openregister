<?php

/**
 * Where a nomination's appraisal and retention period come from.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Archival
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/retention-management/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Archival;

/**
 * The sources ArchivalNominationService derives from, in order: the
 * selectielijst row, the schema's default, a local override of the period.
 * Each step says which rule it applied; a missing source is named.
 *
 * @spec openspec/specs/retention-management/spec.md
 */
final class NominationFound {

	/**
	 * What a derivation holds before any source contributed.
	 *
	 * @var array{appraisal: null, period: null, rule: null, selectionListRow: null, source: null}
	 */
	private const NOTHING_FOUND = [
		'appraisal' => null,
		'period' => null,
		'rule' => null,
		'selectionListRow' => null,
		'source' => null,
	];

	/**
	 * The record's effective category: the schema's, unless the record names its own.
	 *
	 * The same resolver decides it at creation (DECISIONS row 48), so a record
	 * is created and nominated under one category.
	 *
	 * @param NominationRun $run The record and its schema's archive block.
	 *
	 * @return string|null The category, or null when none is declared.
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	public function category(NominationRun $run): ?string {
		return (new ClassificationOverride())->effectiveForRecord(
			declaration: new CategoryDeclaration(archive: $run->archive),
			data: $run->object->getObject(),
			retention: $run->object->getRetention()
		);
	}//end category()

	/**
	 * What the selectielijst row for this category decides, if there is one.
	 *
	 * @param array<string, mixed>|null $entry          The row, or null when there is none.
	 * @param string|null               $classification The effective category.
	 *
	 * @return array<string, string|null> The appraisal, period, rule, row and source; all null without a row.
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	public function fromSelectionList(?array $entry, ?string $classification): array {
		if ($entry === null) {
			return self::NOTHING_FOUND;
		}

		return [
			'appraisal' => ArchivalText::fromStringOrInt(value: ($entry['archiefnominatie'] ?? null)),
			'period' => ArchivalText::fromStringOrInt(value: ($entry['bewaartermijn'] ?? null)),
			'rule' => ArchivalNominationService::RULE_SELECTION_LIST,
			'selectionListRow' => (ArchivalText::fromStringOrInt(value: ($entry['categorie'] ?? null)) ?? $classification),
			'source' => ArchivalText::fromStringOrInt(value: ($entry['bron'] ?? null)),
		];
	}//end fromSelectionList()

	/**
	 * Take the appraisal and period from the schema's default, when the selectielijst gave no appraisal.
	 *
	 * The row and source a selectielijst row contributed are kept.
	 *
	 * @param array<string, string|null> $found   The derivation so far.
	 * @param array<string, mixed>       $archive The schema's archive block.
	 *
	 * @return array<string, string|null> The derivation.
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	public function withSchemaDefault(array $found, array $archive): array {
		$found['appraisal'] = ArchivalText::fromStringOrInt(value: ($archive['defaultNominatie'] ?? null));
		$found['period'] = ArchivalText::fromStringOrInt(value: ($archive['defaultBewaartermijn'] ?? null));
		if ($found['appraisal'] !== null) {
			// A translated `x-openregister-archival` block says so itself,
			// so the nomination names the declaration it actually came from
			// rather than crediting an `archive` column nobody filled in.
			$found['rule'] = ($archive['defaultRule'] ?? ArchivalNominationService::RULE_SCHEMA_DEFAULT);
		}

		return $found;
	}//end withSchemaDefault()

	/**
	 * Let a local override take the period, and say so.
	 *
	 * @param array<string, string|null> $found   The derivation so far.
	 * @param array<string, mixed>       $archive The schema's archive block.
	 *
	 * @return array<string, string|null> The derivation.
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	public function withLocalOverride(array $found, array $archive): array {
		$override = ArchivalText::fromStringOrInt(value: ($archive['bewaartermijnOverride'] ?? null));
		if ($override !== null) {
			$found['period'] = $override;
			$found['rule'] = ArchivalNominationService::RULE_LOCAL_OVERRIDE;
		}

		return $found;
	}//end withLocalOverride()

	/**
	 * Say which source was missing, rather than that one was.
	 *
	 * Both places a default can live are named, because "the schema declares no
	 * default nomination" reads as a finished sentence and sent a reader to the
	 * `archive` block alone, which is exactly the half-look that made a schema
	 * declaring retention the vocabulary way unnominatable in silence.
	 *
	 * @param string|null $classification The classification the schema declared, if any.
	 *
	 * @return string The reason.
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	public function missingSourceReason(?string $classification): string {
		$where = ', and neither the schema\'s `archive` block nor its '
			. '`x-openregister-archival` retention block names a default nomination';

		if ($classification !== null) {
			return 'no selectielijst row matches category ' . $classification . $where;
		}

		return 'the schema names no selectielijst category' . $where;
	}//end missingSourceReason()
}//end class
