<?php

/**
 * What happens to a record, decided when its business use ends.
 *
 * 🔴 NOTHING NOMINATED AN OBJECT WHEN IT CLOSED. `RetentionService::
 * applyArchivalMetadata()` runs once, at creation, and returns early the moment
 * `archiefnominatie` is set, so the archival future of a record was decided
 * before anybody knew how the case would end. A resultaat is what drives a
 * selectielijst row, and a resultaat does not exist at creation.
 *
 * 🔴 AND A NOMINATION COMPUTED ON DEMAND CANNOT BE ARGUED WITH LATER, because
 * the selectielijst will have changed. So it is derived when the object reaches
 * a terminal lifecycle state, WRITTEN on the object with the row and the rule
 * that produced it, and recomputed only by an explicit act that records who
 * asked and why.
 *
 * 🔴 AN OBJECT NOBODY CAN NOMINATE IS REPORTED, NOT SKIPPED. A record with no
 * selectielijst row and no schema default has no archival future at all, and
 * silence there is the failure mode that keeps personal data past its lawful
 * term. It gets a nomination block saying `unnominatable` and why, which reads
 * back on the object, plus a warning in the log.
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
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/retention-management/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Archival;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Kernel\Contracts\Compliance\LifecycleFinalStatesInterface;
use Psr\Log\LoggerInterface;

/**
 * Derives, writes and recomputes an object's archival nomination.
 *
 * @psalm-suppress UnusedClass
 */
class ArchivalNominationService implements ArchivalNominationServiceInterface, ArchivalNominationTriggerInterface {

	/**
	 * The selectielijst row the schema's classification points at decided it.
	 */
	public const RULE_SELECTION_LIST = 'selection_list';

	/**
	 * The schema's own archive defaults decided it.
	 */
	public const RULE_SCHEMA_DEFAULT = 'schema_default';

	/**
	 * The schema's `bewaartermijnOverride`, a deliberate local decision.
	 */
	public const RULE_LOCAL_OVERRIDE = 'local_override';

	/**
	 * The schema's `x-openregister-archival` retention block decided it.
	 *
	 * A schema that declares retention the vocabulary way has said what happens
	 * to its rows when their term runs out, and that is a nomination whether or
	 * not anybody also filled in the `archive` column.
	 */
	public const RULE_ARCHIVAL_ANNOTATION = 'archival_annotation';

	/**
	 * Why a record on a schema that asks for no archiving is not nominated.
	 *
	 * Written out rather than left implicit, because "not applicable" and "we
	 * looked in one of the two places" read identically from the outside, and
	 * the second is the bug this reason exists to make visible.
	 */
	public const NOTHING_DECLARES_ARCHIVING = 'this schema declares neither an `archive` block with '
		. '`enabled: true` nor an `x-openregister-archival` retention block, so nothing says what '
		. 'happens to its records when their business use ends';

	/**
	 * Writes the nomination onto the record.
	 *
	 * @var NominationRecordWriter
	 */
	private readonly NominationRecordWriter $writer;

	/**
	 * Constructor.
	 *
	 * @param NominationDerivation          $derivation       Derives the appraisal, the period and the disposal date.
	 * @param LoggerInterface               $logger           Where an unnominatable record is reported.
	 * @param LifecycleFinalStatesInterface $finalStates      Answers whether a declared `final` ends at a state.
	 * @param ArchivalDeclarationReader     $declarations     Reads both places a schema can declare archiving.
	 */
	public function __construct(
		private readonly NominationDerivation $derivation,
		private readonly LoggerInterface $logger,
		private readonly LifecycleFinalStatesInterface $finalStates,
		private readonly ArchivalDeclarationReader $declarations,
	) {
		$this->writer = new NominationRecordWriter();
	}//end __construct()

	/**
	 * Is this lifecycle value one the schema declares as an end?
	 *
	 * The vocabulary is `x-openregister-lifecycle.final`, the same declaration
	 * the transition engine locks moves out of. Reading it here rather than
	 * keeping a second list is the point: a state that stops being an end stops
	 * nominating on the same day.
	 *
	 * 🔴 A LIST OF STATE STRINGS CANNOT DESCRIBE A LIFECYCLE WHOSE STATES ARE
	 * ROWS. When the lifecycle field is a `$ref`, the value reaching here is the
	 * uuid of a row every tenant creates for itself, so a list written in the
	 * schema names nothing and NOTHING IS EVER TERMINAL: no error, no log, no
	 * nomination, and a closed dossier with no archival future. So `final` also
	 * takes `{ from: <schema>, field: <property> }`, resolved against the
	 * referenced row; see {@see LifecycleFinalStatesInterface}. A graph-mode
	 * annotation already says the same thing in `graph.schema` and
	 * `graph.finalField`, so it is read there rather than declared twice.
	 *
	 * @param Schema $schema The object's schema.
	 * @param string $state  The lifecycle value the object just reached.
	 *
	 * @return bool True when the schema calls this state an end.
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	#[\Override]
	public function isTerminalState(Schema $schema, string $state): bool {
		if (trim($state) === '') {
			return false;
		}

		$final = $this->finalDeclaration(schema: $schema);
		if ($final === null) {
			return false;
		}

		return $this->finalStates->isFinalState(final: $final, state: $state);
	}//end isTerminalState()

	/**
	 * The schema's `final` declaration: an explicit one, else the graph block's.
	 *
	 * @param Schema $schema The object's schema.
	 *
	 * @return array<mixed>|null The declaration, or null when the schema declares no end.
	 */
	private function finalDeclaration(Schema $schema): ?array {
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
	 * Derive this object's archival future and write it down.
	 *
	 * The object is mutated and returned; persisting it is the caller's job, so
	 * a nomination taken during a write joins that write rather than racing it.
	 *
	 * The trigger written on the block is `closure`: the record reached the end of its business use.
	 *
	 * @param ObjectEntity $object The record whose business use has ended.
	 * @param Schema       $schema Its schema, holding the archive block.
	 *
	 * @return array<string, mixed> The nomination block that was written.
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	#[\Override]
	public function nominate(ObjectEntity $object, Schema $schema): array {
		return $this->nominateFor(run: new NominationRun(object: $object, schema: $schema), cause: new NominationCause(trigger: 'closure'));
	}//end nominate()

	/**
	 * Derive this object's archival future again, on request, and write it down.
	 *
	 * The trigger written on the block is `recompute`, with who asked and why.
	 *
	 * @param NominationRecompute $request The record, its schema (holding the archive block), who asked and why.
	 *
	 * @return array<string, mixed> The nomination block that was written.
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	#[\Override]
	public function recompute(NominationRecompute $request): array {
		$cause = new NominationCause(trigger: 'recompute', actor: $request->actor, reason: $request->reason);
		return $this->nominateFor(run: new NominationRun(object: $request->object, schema: $request->schema), cause: $cause);
	}//end recompute()

	/**
	 * Give one record its own selectielijst category, then derive its nomination again.
	 *
	 * The category is kept in the retention block under
	 * ClassificationOverride::ASSIGNMENT_KEY, with who assigned it, when and why,
	 * and wins over the record's override property and the schema's category. A
	 * null category removes the assignment. The record is mutated, not persisted.
	 *
	 * @param NominationRecompute $request        The record, its schema, who asked and why.
	 * @param string|null         $classification The category to assign, or null to remove the assignment.
	 *
	 * @return array<string, mixed> The nomination block that was written.
	 *
	 * @throws ValidationException When the category matches no selectielijst row.
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	#[\Override]
	public function reclassify(NominationRecompute $request, string|null $classification): array {
		$this->derivation->assertKnownCategory(classification: $classification);
		$this->writer->assignClassification(request: $request, classification: $classification);

		$cause = new NominationCause(trigger: 'reclassify', actor: $request->actor, reason: $request->reason);
		return $this->nominateFor(run: new NominationRun(object: $request->object, schema: $request->schema), cause: $cause);
	}//end reclassify()

	/**
	 * Derive this object's archival future and write it down, for one cause.
	 *
	 * @param NominationRun   $run   The record and its schema.
	 * @param NominationCause $cause What asked for the nomination, and who and why for a recompute.
	 *
	 * @return array<string, mixed> The nomination block that was written.
	 */
	private function nominateFor(NominationRun $run, NominationCause $cause): array {
		$run->archive = $this->declarations->read(object: $run->object, schema: $run->schema);
		if ($run->archive === []) {
			return ['status' => self::STATUS_NOT_APPLICABLE, 'unnominatableReason' => self::NOTHING_DECLARES_ARCHIVING];
		}

		return $this->nominateDeclared(run: $run, cause: $cause);
	}//end nominateFor()

	/**
	 * Derive and record the nomination of an object whose schema declares archiving.
	 *
	 * @param NominationRun   $run   The run, with the object's archive declaration read.
	 * @param NominationCause $cause Why the nomination is (re)computed.
	 *
	 * @return array<string, mixed> The written nomination block.
	 */
	private function nominateDeclared(NominationRun $run, NominationCause $cause): array {
		$derived = $this->derivation->derive(run: $run);
		$block = $this->writer->openBlock(status: $derived['status'], cause: $cause);
		if ($derived['status'] === self::STATUS_UNNOMINATABLE) {
			$block['unnominatableReason'] = $derived['reason'];
			return $this->recordUnnominatable(run: $run, block: $block);
		}

		$run->derived = $derived;
		$block = $this->writer->withRule(block: $block, derived: $derived);
		$this->writer->write(run: $run, block: $block);

		return $block;
	}//end nominateDeclared()

	/**
	 * Report and record that a record which reached its end cannot be nominated.
	 *
	 * @param NominationRun        $run   The record.
	 * @param array<string, mixed> $block The nomination block, naming its unnominatableReason.
	 *
	 * @return array<string, mixed> The nomination block that was written.
	 */
	private function recordUnnominatable(NominationRun $run, array $block): array {
		$this->logger->warning(
			'[ArchivalNominationService] ' . (string)$run->object->getUuid()
			. ' reached a terminal state and cannot be nominated: ' . $block['unnominatableReason']
		);

		$this->writer->write(run: $run, block: $block);

		return $block;
	}//end recordUnnominatable()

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
	private function graphFinal(array $annotation): ?array {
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
