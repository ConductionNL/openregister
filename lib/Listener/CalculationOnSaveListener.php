<?php

/**
 * OpenRegister CalculationOnSaveListener
 *
 * Subscribes to ObjectCreatingEvent + ObjectUpdatingEvent. For each
 * `materialise: true` calculation declared on the schema, runs the
 * evaluator and patches the field into the object payload before
 * persistence.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use DateTimeInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Listener\Support\CalculationOnSaveEngine;
use OCA\OpenRegister\Listener\Support\CalculationOnSaveLookups;
use OCA\OpenRegister\Listener\Support\CalculationSaveRun;
use OCA\OpenRegister\Service\Calculation\AbsentOperand;
use OCA\OpenRegister\Service\Calculation\EvaluationException;
use OCA\OpenRegister\Service\Calculation\Moment\MomentArming;
use OCA\OpenRegister\Service\Calculation\Moment\SavedObject;
use OCA\OpenRegister\Service\Calculation\SequenceContext;
use OCA\OpenRegister\Service\Rules\RuleDescriptor;
use OCA\OpenRegister\Service\Rules\RuleRunRecorderInterface;
use OCA\OpenRegister\Service\Rules\RuleRunSubject;
use OCA\OpenRegister\Service\Rules\RuleTrace;
use OCA\OpenRegister\Service\Rules\RuleVocabulary;
use OCA\OpenRegister\Service\Schemas\ProcessDeclarationValidators;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Materialises declared calculations into the object payload on create/update.
 *
 * Iteration order: declaration order in the annotation. A calculation
 * may reference another calculation declared earlier. The validator's
 * cycle check guarantees the graph is acyclic.
 *
 * @spec openspec/specs/computed-fields/spec.md
 *
 * @template-implements IEventListener<ObjectCreatingEvent|ObjectUpdatingEvent>
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The listener legitimately wires the
 *   schema mapper, the pure evaluator, the cross-object reference resolver, the logger,
 *   and the two object/schema/event DB + event types it bridges; each is a distinct
 *   collaborator in the save-time materialisation pipeline and none can be folded away.
 */
class CalculationOnSaveListener implements IEventListener {
	/**
	 * Wire collaborators used to look up schema calculations.
	 *
	 * @param CalculationOnSaveLookups $lookups  Schema, register, counter and log.
	 * @param CalculationOnSaveEngine  $engine   Evaluator and payload builder.
	 * @param RuleRunRecorderInterface $ruleRuns Records each calculation's verdict for the rule inventory.
	 * @param MomentArming|null        $moments  Arms the moments of step temporal calculations (design D-4).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 * @spec openspec/specs/computed-fields/spec.md
	 * @spec openspec/specs/computed-fields/spec.md
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function __construct(
		private readonly CalculationOnSaveLookups $lookups,
		private readonly CalculationOnSaveEngine $engine,
		private readonly RuleRunRecorderInterface $ruleRuns,
		private readonly ?MomentArming $moments = null,
	) {
	}//end __construct()

	/**
	 * Run materialised calculations before the object is persisted.
	 *
	 * @param Event $event Inbound dispatcher event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	#[\Override]
	public function handle(Event $event): void {
		if ($event instanceof ObjectCreatingEvent) {
			$this->process(object: $event->getObject(), isUpdate: false);
			return;
		}

		if ($event instanceof ObjectUpdatingEvent) {
			$this->process(object: $event->getNewObject(), isUpdate: true);
			return;
		}
	}//end handle()

	/**
	 * Apply each materialised calculation to the object data.
	 *
	 * The evaluation payload is the object's data enriched with the synthetic
	 * `@self` system metadata, pre-resolved `@ref.<name>` cross-object
	 * references and pre-resolved `@aggregate.<name>` aggregate references,
	 * shared with the temporal re-evaluation sweep via CalculationPayloadBuilder
	 * so both paths evaluate against one payload shape. References are read as
	 * the system, bounded by the saving object's tenant (ReferenceTenantGuard),
	 * and never fail the save.
	 *
	 * The sequence-consumption context is built ONLY on create. Passing it to
	 * the evaluator lets `{ "sequence": … }` nodes reserve exactly one running
	 * number per object; on update the context is null so a re-materialise
	 * never burns a fresh number.
	 *
	 * @param ObjectEntity $object Object being created or updated.
	 * @param bool $isUpdate True when the object is being updated.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	private function process(ObjectEntity $object, bool $isUpdate): void {
		$schema = $this->loadSchema(object: $object);
		$calcs = $this->getCalculations(schema: $schema);
		if ($calcs === null) {
			return;
		}

		$data = $this->engine->payloadBuilder->build(object: $object, schema: $schema);
		$sequenceContext = null;
		if ($isUpdate === false) {
			$sequenceContext = $this->buildSequenceContext(object: $object, schema: $schema);
		}

		$run = new CalculationSaveRun(object: $object, slug: (string)($schema->getSlug() ?? ''), sequenceContext: $sequenceContext, payload: $data);
		$this->applyAll(run: $run, calcs: $calcs);

		$this->armMoments(saved: new SavedObject(object: $object, schema: $schema, payload: $run->payload()));
	}//end process()

	/**
	 * Arm the moments of the step temporal calculations at their next crossing (design D-4).
	 *
	 * A failure is logged and never fails the save: the read still derives the value, and the next
	 * save of the object arms again.
	 *
	 * @param SavedObject $saved The object being saved, its schema and the payload of the save.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
	 */
	private function armMoments(SavedObject $saved): void {
		if ($this->moments === null) {
			return;
		}

		try {
			$this->moments->arm(saved: $saved);
		} catch (Throwable $e) {
			$this->lookups->logger->warning(
				message: '[CalculationOnSaveListener] Moments not armed for ' . (string) $saved->object->getUuid() . ': ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__, 'exception' => $e]
			);
		}
	}//end armMoments()

	/**
	 * Apply every calculation in declaration order, then write the payload back.
	 *
	 * The synthetic @self, @ref and @aggregate are stripped before persisting;
	 * they are a runtime aid for the evaluator, not user data.
	 *
	 * @param CalculationSaveRun   $run   The pass.
	 * @param array<string, mixed> $calcs The declared calculations.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	private function applyAll(CalculationSaveRun $run, array $calcs): void {
		// One batch per save: the rule summaries of every calculation are read together.
		$this->ruleRuns->beginBatch();
		try {
			$this->applyEach(run: $run, calcs: $calcs);
		} finally {
			$this->ruleRuns->endBatch();
		}

		$data = $this->engine->payloadBuilder->stripSyntheticKeys(data: $run->payload());
		if ($run->changed() === true) {
			$run->object->setObject($data);
		}
	}//end applyAll()

	/**
	 * Apply each declared calculation in declaration order.
	 *
	 * @param CalculationSaveRun   $run   The pass.
	 * @param array<string, mixed> $calcs The declared calculations.
	 *
	 * @return void
	 */
	private function applyEach(CalculationSaveRun $run, array $calcs): void {
		foreach ($calcs as $name => $spec) {
			$calc = new CalculationApplyRun();
			$calc->pass = $run;
			$calc->name = (string)$name;
			$calc->expression = ($spec['expression'] ?? null);
			$this->applyOne(calc: $calc, spec: $spec);
		}
	}//end applyEach()

	/**
	 * Apply one declared calculation, when it is due.
	 *
	 * @param CalculationApplyRun $calc The calculation in this pass.
	 * @param mixed               $spec Its declaration.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	private function applyOne(CalculationApplyRun $calc, mixed $spec): void {
		if ($this->isDue(spec: $spec, sequenceContext: $calc->pass->sequenceContext) === false) {
			return;
		}

		if ($this->keptForUnresolvedReference(calc: $calc) === true) {
			return;
		}

		$this->evaluateInto(calc: $calc);
	}//end applyOne()

	/**
	 * Whether a declaration is a materialised calculation this save evaluates.
	 *
	 * A calculation switched off from the rule inventory is not evaluated and
	 * writes nothing: the switch has to bite HERE, at the one place a
	 * materialised calculation is applied, or it is a control that reports a
	 * state it does not cause.
	 *
	 * @param mixed                $spec            The declaration.
	 * @param SequenceContext|null $sequenceContext The create-only context.
	 *
	 * @return bool True when it is evaluated.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	private function isDue(mixed $spec, ?SequenceContext $sequenceContext): bool {
		if (is_array($spec) === false || ($spec['enabled'] ?? true) === false) {
			return false;
		}

		if (($spec['materialise'] ?? false) !== true) {
			return false;
		}

		return $this->keepsStoredNumber(expression: ($spec['expression'] ?? null), sequenceContext: $sequenceContext) === false;
	}//end isDue()

	/**
	 * Whether an update must leave a sequence-bearing calculation alone.
	 *
	 * A `sequence` reserves its number exactly once, on create, through the
	 * SequenceContext. On update the context is deliberately null, but the
	 * evaluator then resolves the `sequence` node to null and `concat` renders
	 * that as "", so re-materialising would OVERWRITE the number assigned at
	 * create ("2026-0013" -> "2026-"). The field is skipped and the stored
	 * value left untouched. openregister#3075.
	 *
	 * @param mixed                $expression      The calculation's expression.
	 * @param SequenceContext|null $sequenceContext The create-only context.
	 *
	 * @return bool True when the stored value is kept.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	private function keepsStoredNumber(mixed $expression, ?SequenceContext $sequenceContext): bool {
		return $sequenceContext === null
			&& $this->engine->evaluator->expressionUsesSequence($expression) === true;
	}//end keepsStoredNumber()

	/**
	 * Keep the stored value when a reference the expression reads came back empty.
	 *
	 * A calculation that reads a reference which had something to resolve and
	 * still came back empty (target missing, outside the tenant, read failed)
	 * would evaluate against nothing and write null over a good stored value.
	 * The stored value is kept and the rule run log says why.
	 *
	 * @param CalculationApplyRun $calc The calculation in this pass.
	 *
	 * @return bool True when the calculation is skipped.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	private function keptForUnresolvedReference(CalculationApplyRun $calc): bool {
		$unresolved = $this->engine->payloadBuilder->unresolvedReferencesUsedBy(
			payload: $calc->pass->payload(),
			expression: $calc->expression
		);
		if ($unresolved === []) {
			return false;
		}

		$message = sprintf('Reference %s could not be resolved; the stored value was kept.', implode(', ', $unresolved));
		$this->recordRun(calc: $calc, trace: new RuleTrace(verdict: RuleVocabulary::VERDICT_ERROR, message: $message));
		return true;
	}//end keptForUnresolvedReference()

	/**
	 * Evaluate one calculation and write its value into the payload.
	 *
	 * @param CalculationApplyRun $calc The calculation in this pass.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	private function evaluateInto(CalculationApplyRun $calc): void {
		$run = $calc->pass;
		try {
			$value = $this->engine->evaluator->evaluate($run->payload(), $calc->expression, $run->sequenceContext);
		} catch (EvaluationException $e) {
			$this->recordFailure(calc: $calc, error: $e);
			return;
		}

		if ($this->keptForAbsentOperand(calc: $calc, value: $value) === true) {
			return;
		}

		$this->recordRun(calc: $calc, trace: new RuleTrace(verdict: RuleVocabulary::VERDICT_FIRED));
		$run->write(name: $calc->name, value: $this->serialise(value: $value));
	}//end evaluateInto()

	/**
	 * Log a calculation that could not be evaluated and record its error verdict.
	 *
	 * @param CalculationApplyRun $calc  The calculation in this pass.
	 * @param EvaluationException $error Why it could not be evaluated.
	 *
	 * @return void
	 */
	private function recordFailure(CalculationApplyRun $calc, EvaluationException $error): void {
		$this->lookups->logger->warning(
			sprintf('Calculation "%s" failed on %s: %s', $calc->name, (string)$calc->pass->object->getUuid(), $error->getMessage())
		);
		$this->recordRun(calc: $calc, trace: new RuleTrace(verdict: RuleVocabulary::VERDICT_ERROR, message: $error->getMessage()));
	}//end recordFailure()

	/**
	 * Whether the value came out empty because an operand is absent.
	 *
	 * Then nothing was computed, so the stored value stays and the run log
	 * names the operand.
	 *
	 * @param CalculationApplyRun $calc  The calculation in this pass.
	 * @param mixed               $value The evaluated value.
	 *
	 * @return bool True when the stored value was kept.
	 */
	private function keptForAbsentOperand(CalculationApplyRun $calc, mixed $value): bool {
		if ($value !== null) {
			return false;
		}

		$absent = (new AbsentOperand())->firstIn(payload: $calc->pass->payload(), names: $this->engine->evaluator->referencedProperties($calc->expression));
		if ($absent === null) {
			return false;
		}

		$this->recordRun(calc: $calc, trace: new RuleTrace(verdict: RuleVocabulary::VERDICT_NO_MATCH, operand: $absent, operandValue: 'null'));
		return true;
	}//end keptForAbsentOperand()

	/**
	 * Record one calculation's verdict against the rule run log.
	 *
	 * A calculation has no condition, so it reaches three of the four
	 * verdicts: it evaluated, it could not be evaluated, or it came out empty
	 * because an operand it reads is absent (`no_match`, naming the operand).
	 *
	 * @param CalculationApplyRun $calc  The calculation in this pass (object and schema slug).
	 * @param RuleTrace           $trace The verdict this evaluation reached.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RuleDescriptor::idFor is the published
	 *   derivation of a rule id; a descriptor built here would carry a declaration this
	 *   path has no use for.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	private function recordRun(CalculationApplyRun $calc, RuleTrace $trace): void {
		$run = $calc->pass;
		if ($run->slug === '') {
			return;
		}

		$this->ruleRuns->record(
			subject: new RuleRunSubject(
				ruleId: RuleDescriptor::idFor(kind: RuleVocabulary::KIND_CALCULATION, schemaSlug: $run->slug, key: $calc->name),
				schemaSlug: $run->slug,
				objectUuid: ($run->object->getUuid() ?? null),
				registerSlug: ($run->object->getRegister() ?? null)
			),
			trace: $trace
		);
	}//end recordRun()

	/**
	 * Build the per-create SequenceContext binding the object's register + schema scope.
	 *
	 * Returns null when the numeric register/schema ids cannot be resolved, in
	 * which case a `sequence` node simply yields null rather than failing the
	 * save. The schema is already resolved (it carries the numeric PK); the
	 * register reference is resolved through the RegisterMapper.
	 *
	 * @param ObjectEntity $object The object being created.
	 * @param Schema $schema The resolved schema (carries the numeric id).
	 *
	 * @return SequenceContext|null The bound context, or null when the scope ids are unresolvable.
	 */
	private function buildSequenceContext(ObjectEntity $object, Schema $schema): ?SequenceContext {
		$schemaId = (int)$schema->getId();
		$registerId = 0;
		if ($schemaId > 0) {
			$registerId = $this->registerIdOf(object: $object);
		}

		if ($registerId <= 0) {
			return null;
		}

		return new SequenceContext(service: $this->lookups->sequences, registerId: $registerId, schemaId: $schemaId);
	}//end buildSequenceContext()

	/**
	 * The numeric id of the object's register, or 0 when it cannot be resolved.
	 *
	 * RBAC and multitenancy are bypassed: the create event fires in a context
	 * that may have no active organisation, so the default tenant-scoped find()
	 * would not resolve a register referenced purely by its numeric id and the
	 * `sequence` node would silently yield null.
	 *
	 * @param ObjectEntity $object The object being created.
	 *
	 * @return int The register id, or 0.
	 */
	private function registerIdOf(ObjectEntity $object): int {
		$registerRef = $object->getRegister();
		if ($registerRef === null || $registerRef === '') {
			return 0;
		}

		try {
			return (int)$this->lookups->registerMapper->find($registerRef, false, false)->getId();
		} catch (Throwable $e) {
			$this->lookups->logger->warning(
				sprintf('Sequence context: could not resolve register "%s": %s', (string)$registerRef, $e->getMessage())
			);
			return 0;
		}
	}//end registerIdOf()

	/**
	 * Render a calculation result into a JSON-friendly value.
	 *
	 * @param mixed $value Raw value returned by the evaluator.
	 *
	 * @return mixed JSON-serialisable representation of the value.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	private function serialise(mixed $value): mixed {
		if ($value instanceof DateTimeInterface) {
			return $value->format(DATE_ATOM);
		}

		return $value;
	}//end serialise()

	/**
	 * Look up the schema referenced by an object instance.
	 *
	 * @param ObjectEntity $object Object whose schema reference to resolve.
	 *
	 * @return Schema|null Resolved schema, or null on lookup failure.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	private function loadSchema(ObjectEntity $object): ?Schema {
		$ref = $object->getSchema();
		if ($ref === null || $ref === '') {
			return null;
		}

		try {
			// System read: the definition serves this step's own work (register-schema-read-rbac).
			return $this->lookups->schemaMapper->find($ref, _rbac: false, _multitenancy: false);
		} catch (Throwable $e) {
			return null;
		}
	}//end loadSchema()

	/**
	 * Read every declared calculation: the `x-openregister-calculations`
	 * configuration block, plus the `calculation` key on each property.
	 *
	 * A `calculation` key a property form forwarded materialises through
	 * exactly this path, so an authored expression and a hand-written
	 * annotation produce the same stored value.
	 *
	 * @param Schema|null $schema Schema to inspect, or null when none was found.
	 *
	 * @return array<string, mixed>|null Calculations map, or null when nothing is declared.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	private function getCalculations(?Schema $schema): ?array {
		if ($schema === null) {
			return null;
		}

		$config = ($schema->getConfiguration() ?? []);
		$merged = ProcessDeclarationValidators::propertyCalculations()->merge(
			annotation: $this->arrayOrEmpty(value: ($config['x-openregister-calculations'] ?? [])),
			properties: $this->arrayOrEmpty(value: $schema->getProperties())
		);
		if ($merged === []) {
			return null;
		}

		return $merged;
	}//end getCalculations()

	/**
	 * The value when it is an array, else the empty array.
	 *
	 * @param mixed $value The value.
	 *
	 * @return array<mixed>
	 */
	private function arrayOrEmpty(mixed $value): array {
		if (is_array($value) === false) {
			return [];
		}

		return $value;
	}//end arrayOrEmpty()
}//end class
