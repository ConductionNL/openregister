<?php

/**
 * Derives what a record's nomination should be: category, rule, appraisal and disposal date.
 *
 * Split out of ArchivalNominationService.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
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
 * @spec openspec/specs/retention-management/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Archival;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Service\RetentionClock;
use OCA\OpenRegister\Service\RetentionServiceInterface;

/**
 * Works out the nomination a record gets, without writing anything.
 *
 * @spec openspec/specs/retention-management/spec.md
 */
class NominationDerivation {

	/**
	 * A derivation the selectielijst contributed nothing to.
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
	 * Constructor.
	 *
	 * @param RetentionServiceInterface $retentionService Owns the selectielijst lookup and the date arithmetic.
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	public function __construct(
		private readonly RetentionServiceInterface $retentionService,
	) {
	}//end __construct()

	/**
	 * Decide the appraisal, the retention period and where each came from.
	 *
	 * @param NominationRun $run The record, its schema and its archiving declaration; the effective category is noted on it.
	 *
	 * @return array<string, mixed> The derivation, or a status of unnominatable with a reason.
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	public function derive(NominationRun $run): array {
		// The schema's category, unless this record names its own (DECISIONS
		// row 48). The same resolver decides it at creation, so a record is
		// created and nominated under one category.
		$archive = $run->archive;
		$classification = $this->categoryOf(run: $run);
		$run->classification = $classification;

		$found = $this->fromSelectionList(classification: $classification);
		if ($found['appraisal'] === null) {
			$found = $this->withSchemaDefault(found: $found, archive: $archive);
		}

		if ($found['appraisal'] === null) {
			return $this->unnominatable(reason: $this->missingSourceReason(classification: $classification));
		}

		$found = $this->withLocalOverride(found: $found, archive: $archive);

		return $this->dated(run: $run, found: $found);
	}//end derive()

	/**
	 * The effective category: the schema's, unless the record names its own.
	 *
	 * @param NominationRun $run The record, its schema and its archiving declaration.
	 *
	 * @return string|null The category.
	 */
	private function categoryOf(NominationRun $run): string|null {
		return (new ClassificationOverride())->effectiveForRecord(
			declaration: new CategoryDeclaration(archive: $run->archive),
			data: $run->object->getObject(),
			retention: $run->object->getRetention()
		);
	}//end categoryOf()

	/**
	 * Refuse a category that matches no selectielijst row.
	 *
	 * @param string|null $classification The category to assign, or null to clear the assignment.
	 *
	 * @return void
	 *
	 * @throws ValidationException When the category matches no selectielijst row.
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	public function assertKnownCategory(string|null $classification): void {
		if ($classification !== null && $this->entryFor(classification: $classification) === null) {
			throw new ValidationException(
				message: 'The selectielijst category "' . $classification . '" matches no selectielijst row.'
			);
		}
	}//end assertKnownCategory()

	/**
	 * What the selectielijst row for this category decides, if there is one.
	 *
	 * @param string|null $classification The effective category.
	 *
	 * @return array<string, string|null> The appraisal, period, rule, row and source; all null without a row.
	 */
	private function fromSelectionList(string|null $classification): array {
		$entry = $this->entryFor(classification: $classification);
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
	 * The selectielijst row for a category, or null when there is no category or no row.
	 *
	 * @param string|null $classification The effective category.
	 *
	 * @return array<string, mixed>|null The row.
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	public function entryFor(string|null $classification): array|null {
		if ($classification === null) {
			return null;
		}

		return $this->retentionService->lookupSelectielijstEntry($classification);
	}//end entryFor()

	/**
	 * Take the appraisal and period from the schema's default, when the selectielijst gave no appraisal.
	 *
	 * The row and source a selectielijst row contributed are kept.
	 *
	 * @param array<string, string|null> $found   The derivation so far.
	 * @param array<string, mixed>       $archive The schema's archive block.
	 *
	 * @return array<string, string|null> The derivation.
	 */
	private function withSchemaDefault(array $found, array $archive): array {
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
	 */
	private function withLocalOverride(array $found, array $archive): array {
		$override = ArchivalText::fromStringOrInt(value: ($archive['bewaartermijnOverride'] ?? null));
		if ($override !== null) {
			$found['period'] = $override;
			$found['rule'] = ArchivalNominationService::RULE_LOCAL_OVERRIDE;
		}

		return $found;
	}//end withLocalOverride()

	/**
	 * Count the disposal date, and refuse a period that cannot be counted.
	 *
	 * A record kept forever has no disposal date to count, and demanding one
	 * would make every permanently preserved dossier unnominatable.
	 *
	 * @param NominationRun        $run   The record, its schema and its effective category.
	 * @param array<string, mixed> $found What the selectielijst, the schema default and a local override contributed.
	 *
	 * @return array<string, mixed> The derivation, or a status of unnominatable with a reason.
	 */
	private function dated(NominationRun $run, array $found): array {
		$period = $found['period'];
		$disposalDate = $this->disposalDateOf(run: $run, period: $period);

		if ($this->cannotBeCounted(found: $found, disposalDate: $disposalDate) === true) {
			return $this->unnominatable(reason: 'the retention period ' . $period . ' could not be counted from any date on this record');
		}

		$nominated = [
			'status' => ArchivalNominationService::STATUS_NOMINATED,
			'disposalDate' => $disposalDate,
			'classification' => $run->classification,
		];
		return $nominated + $found;
	}//end dated()

	/**
	 * The disposal date a period gives this record, or null without a period.
	 *
	 * @param NominationRun $run    The record and its schema.
	 * @param string|null   $period The retention period.
	 *
	 * @return string|null The date, when it could be counted.
	 */
	private function disposalDateOf(NominationRun $run, string|null $period): string|null {
		if ($period === null) {
			return null;
		}

		return $this->retentionService->calculateArchiveActionDate(
			clock: new RetentionClock(object: $run->object, schema: $run->schema, retentionPeriod: $period)
		);
	}//end disposalDateOf()

	/**
	 * Whether a period was declared but no disposal date could be counted for a record that is not kept forever.
	 *
	 * @param array<string, string|null> $found        The derivation.
	 * @param string|null                $disposalDate The counted date, or null.
	 *
	 * @return bool True when the record cannot be nominated for it.
	 */
	private function cannotBeCounted(array $found, string|null $disposalDate): bool {
		return $found['period'] !== null
			&& $disposalDate === null
			&& in_array($found['appraisal'], Appraisal::RETAIN_PERMANENTLY_ALIASES, true) === false;
	}//end cannotBeCounted()

	/**
	 * A derivation that could not nominate, and why.
	 *
	 * @param string $reason Which source was missing.
	 *
	 * @return array{status: string, reason: string} The derivation.
	 */
	private function unnominatable(string $reason): array {
		return ['status' => ArchivalNominationService::STATUS_UNNOMINATABLE, 'reason' => $reason];
	}//end unnominatable()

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
	 */
	private function missingSourceReason(string|null $classification): string {
		$where = ', and neither the schema\'s `archive` block nor its '
			. '`x-openregister-archival` retention block names a default nomination';

		if ($classification !== null) {
			return 'no selectielijst row matches category ' . $classification . $where;
		}

		return 'the schema names no selectielijst category' . $where;
	}//end missingSourceReason()

	/**
	 * The schema's `final` declaration: an explicit one, else the graph block's.
	 *
	 * @param Schema $schema The object's schema.
	 *
	 * @return array<mixed>|null The declaration, or null when the schema declares no end.
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	public function finalDeclaration(Schema $schema): array|null {
		$configuration = ($schema->getConfiguration() ?? []);
		$annotation = ($configuration['x-openregister-lifecycle'] ?? null);
		if (is_array($annotation) === false) {
			return null;
		}

		$final = ($annotation['final'] ?? $this->graphFinal(annotation: $annotation));
		if (is_array($final) === false) {
			return null;
		}

		return $final;
	}//end finalDeclaration()

	/**
	 * The reference a graph-mode annotation already declares, read as `final`.
	 *
	 * A graph block names `schema` and `finalField`: the sibling schema its
	 * states live in, and the property on a state row that marks the last one.
	 * That is the reference form written in different words, so a graph-mode
	 * schema gets the same answer without declaring `final` twice. An explicit
	 * `final` still wins, because an author who wrote one meant it.
	 *
	 * @param array<string, mixed> $annotation The `x-openregister-lifecycle` block.
	 *
	 * @return array<string, mixed>|null The reference form, or null when the annotation is not graph mode.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function graphFinal(array $annotation): array|null {
		$graph = ($annotation['graph'] ?? null);
		if (is_array($graph) === false) {
			return null;
		}

		$from = ArchivalText::fromStringOrInt(value: ($graph['schema'] ?? null));
		$field = ArchivalText::fromStringOrInt(value: ($graph['finalField'] ?? null));
		if ($from === null || $field === null) {
			return null;
		}

		return ['from' => $from, 'field' => $field];
	}//end graphFinal()
}//end class
