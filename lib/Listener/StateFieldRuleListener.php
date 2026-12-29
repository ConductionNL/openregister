<?php

/**
 * OpenRegister StateFieldRuleListener
 *
 * Refuses a write that leaves a field the state requires empty, that changes a
 * field the state freezes, or that fails a state's entry or exit condition.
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
 *
 * @spec openspec/specs/row-field-level-security/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Kernel\Contracts\Core\StateFieldRulesInterface;
use OCA\OpenRegister\Listener\Support\RequiredFieldAnswers;
use OCA\OpenRegister\Listener\Support\StateFieldVersion;
use OCA\OpenRegister\Listener\Support\StateFieldWrite;
use OCA\OpenRegister\Service\Lifecycle\StateConditionEvaluatorInterface;
use OCA\OpenRegister\Service\Lifecycle\StateCrossing;
use OCA\OpenRegister\Service\Lifecycle\StateFieldRuleResolverInterface;
use OCA\OpenRegister\Service\Lifecycle\StateSave;
use OCA\OpenRegister\Service\Rules\NamedConditionScope;
use OCA\OpenRegister\Service\Rules\RuleDescriptor;
use OCA\OpenRegister\Service\Rules\RuleRunSubject;
use OCA\OpenRegister\Service\Rules\RuleTrace;
use OCA\OpenRegister\Service\Rules\RuleVocabulary;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Throwable;
use OCA\OpenRegister\Listener\Support\StateFieldRulePlatform;

/**
 * The save half of a state's field rules.
 *
 * The render half tells a form what to show; this half makes it true. A form
 * that ignores `@self.fieldRules`, an integration that never asked for it and a
 * script posting JSON all meet the same refusal here, which is the whole reason
 * the rule lives on the schema rather than in each app's form code.
 *
 * Which state each rule is read from is deliberate and different per kind:
 *
 * - `required` is read from the state the object ENDS in. A field required in
 *   `closed` need not be filled while the object is `open`, which is the point
 *   of a per-state rule (design D-2).
 * - `readOnly` and `hidden` are read from the state the object is IN when the
 *   edit is made. "Frozen while it sits in this state" is what an author means,
 *   and it is also the state whose rules the editing form was rendered under.
 *
 * @template-implements IEventListener<ObjectCreatingEvent|ObjectUpdatingEvent>
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The listener is the save path's one
 *   field-rule gate, and every type it names is one step of that gate: the two events it
 *   answers, the schema it reads the declaration from, the two evaluators that decide, and
 *   the four rule-engine types that record the refusal. The same count and the same reason
 *   as LifecycleValidationListener beside it.
 *
 * @spec openspec/specs/row-field-level-security/spec.md
 */
class StateFieldRuleListener implements IEventListener {

	/**
	 * The refusal code an empty required field earns.
	 */
	public const CODE_REQUIRED = 'state-field-required';

	/**
	 * The refusal code a changed read-only field earns.
	 */
	public const CODE_READ_ONLY = 'state-field-read-only';

	/**
	 * The refusal code a written hidden field earns.
	 */
	public const CODE_HIDDEN = 'state-field-hidden';

	/**
	 * Constructor.
	 *
	 * @param StateFieldRulePlatform $platform Schema lookup, rule-run recorder and logger.
	 * @param StateFieldRuleResolverInterface  $resolver        Resolves the rules that apply to this object and user.
	 * @param StateConditionEvaluatorInterface $stateConditions Evaluates a state's entry and exit conditions.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly StateFieldRulePlatform $platform,
		private readonly StateFieldRuleResolverInterface $resolver,
		private readonly StateConditionEvaluatorInterface $stateConditions,
	) {

	}//end __construct()

	/**
	 * Enforce the resulting state's field rules before the write lands.
	 *
	 * @param Event $event Inbound dispatcher event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	#[\Override]
	public function handle(Event $event): void {
		if ($event instanceof ObjectCreatingEvent) {
			$this->enforce(event: $event, newObject: $event->getObject());
			return;
		}

		if ($event instanceof ObjectUpdatingEvent) {
			$this->enforce(event: $event, newObject: $event->getNewObject());
		}
	}//end handle()

	/**
	 * Run every rule the two states carry, and stop the event on the first refusal.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event The event to stop when a rule refuses.
	 * @param ObjectEntity $newObject The object as it would be saved.
	 *
	 * @return void
	 */
	private function enforce(ObjectCreatingEvent|ObjectUpdatingEvent $event, ObjectEntity $newObject): void {
		$schema = $this->loadSchema(object: $newObject);
		if ($schema === null) {
			return;
		}

		$run = new StateFieldSaveRun();
		$run->newObject = $newObject;
		$run->oldObject = self::oldObjectOf(event: $event);
		$run->schema = $schema;

		$refusal = $this->refusalForSave(run: $run);
		if ($refusal === null) {
			return;
		}

		$this->record(run: $run, refusal: $refusal);
		$event->setErrors($refusal);
		$event->stopPropagation();
	}//end enforce()

	/**
	 * The object as currently stored on an update, null on a create.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event The write event.
	 *
	 * @return ObjectEntity|null The stored object.
	 */
	private static function oldObjectOf(ObjectCreatingEvent|ObjectUpdatingEvent $event): ?ObjectEntity {
		if ($event instanceof ObjectUpdatingEvent) {
			return $event->getOldObject();
		}

		return null;
	}//end oldObjectOf()

	/**
	 * The refusal this save earns under the schema's state rules, or null.
	 *
	 * @param StateFieldSaveRun $run The save: both objects and the schema.
	 *
	 * @return array<string, mixed>|null The structured refusal, or null.
	 */
	private function refusalForSave(StateFieldSaveRun $run): ?array {
		$annotation = $this->stateAnnotationOf(schema: $run->schema);
		if ($annotation === null) {
			return null;
		}

		return $this->refusalOf(write: $this->writeOf(run: $run, annotation: $annotation));
	}//end refusalForSave()

	/**
	 * The schema's lifecycle annotation when it declares states, else null.
	 *
	 * @param Schema $schema The object's schema.
	 *
	 * @return array<string, mixed>|null The annotation.
	 */
	private function stateAnnotationOf(Schema $schema): ?array {
		// No state block: nothing this listener can say about the write.
		// Every schema saved before this change takes this exit.
		$annotation = $this->resolver->annotationOf(schema: $schema);
		if ($annotation === null || isset($annotation['states']) === false) {
			return null;
		}

		// The schema's named conditions travel with the annotation, so a state's
		// entry/exit condition and its field rules resolve `$condition` against
		// the library the schema save checked.
		return NamedConditionScope::withLibrary(annotation: $annotation, configuration: $schema->getConfiguration());
	}//end stateAnnotationOf()

	/**
	 * The save as the rules read it: both data sets and both states.
	 *
	 * @param StateFieldSaveRun $run The save: the object as it would be saved and as currently stored.
	 * @param array<string, mixed> $annotation The lifecycle annotation.
	 *
	 * @return StateFieldWrite The write.
	 */
	private function writeOf(StateFieldSaveRun $run, array $annotation): StateFieldWrite {
		$newData = $run->newObject->getObject();
		$oldObject = $run->oldObject;
		$toState = $this->resolver->stateOf(annotation: $annotation, data: $newData);
		$new = new StateFieldVersion(data: $newData, state: $toState);
		if ($oldObject === null) {
			return new StateFieldWrite(annotation: $annotation, new: $new, old: null);
		}

		$oldData = $oldObject->getObject();
		$old = new StateFieldVersion(data: $oldData, state: $this->resolver->stateOf(annotation: $annotation, data: $oldData));
		return new StateFieldWrite(annotation: $annotation, new: $new, old: $old);
	}//end writeOf()

	/**
	 * The refusal of the states' conditions, else of their field rules, else null.
	 *
	 * @param StateFieldWrite $write The save.
	 *
	 * @return array<string, mixed>|null The structured refusal, or null.
	 */
	private function refusalOf(StateFieldWrite $write): ?array {
		$refusal = $this->stateConditions->refusal(
			save: new StateSave(annotation: $write->annotation, newData: $write->newData),
			crossing: new StateCrossing(from: $write->fromState, to: $write->toState)
		);
		if ($refusal !== null) {
			return $refusal;
		}

		return ($this->frozenRefusal(write: $write) ?? $this->requiredRefusal(write: $write));
	}//end refusalOf()

	/**
	 * The refusal a change to a frozen or hidden field earns, read from the state the edit was made in.
	 *
	 * @param StateFieldWrite $write The save.
	 *
	 * @return array<string, mixed>|null The structured refusal, or null.
	 */
	private function frozenRefusal(StateFieldWrite $write): ?array {
		$state = $write->editState();
		if ($write->isCreate() === true || $state === null) {
			return null;
		}

		$rules = $this->resolver->resolveFromAnnotation(annotation: $write->annotation, data: $write->oldData(), state: $state);
		return ($this->readOnlyRefusal(rules: $rules, write: $write) ?? $this->hiddenRefusal(rules: $rules, write: $write));
	}//end frozenRefusal()

	/**
	 * The refusal a changed read-only field earns.
	 *
	 * @param StateFieldRulesInterface $rules The rules of the state the edit was made in.
	 * @param StateFieldWrite $write The save.
	 *
	 * @return array<string, mixed>|null The structured refusal, or null.
	 */
	private function readOnlyRefusal(StateFieldRulesInterface $rules, StateFieldWrite $write): ?array {
		$state = (string)$write->editState();
		foreach ($rules->getReadOnly() as $property) {
			if ($write->changes(property: $property) === true) {
				return [
					'code' => self::CODE_READ_ONLY,
					'field' => $property,
					'state' => $state,
					'message' => ($rules->messageFor(property: $property) ?? sprintf('Field "%s" is read only in state "%s".', $property, $state)),
				];
			}
		}

		return null;
	}//end readOnlyRefusal()

	/**
	 * The refusal a written hidden field earns.
	 *
	 * @param StateFieldRulesInterface $rules The rules of the state the edit was made in.
	 * @param StateFieldWrite $write The save.
	 *
	 * @return array<string, mixed>|null The structured refusal, or null.
	 */
	private function hiddenRefusal(StateFieldRulesInterface $rules, StateFieldWrite $write): ?array {
		$state = (string)$write->editState();
		foreach ($rules->getHidden() as $property) {
			if ($write->changes(property: $property) === true) {
				return [
					'code' => self::CODE_HIDDEN,
					'field' => $property,
					'state' => $state,
					'message' => sprintf('Field "%s" cannot be written in state "%s".', $property, $state),
				];
			}
		}

		return null;
	}//end hiddenRefusal()

	/**
	 * The refusal an empty required field earns, read from the state the object ends in.
	 *
	 * @param StateFieldWrite $write The save.
	 *
	 * @return array<string, mixed>|null The structured refusal, or null.
	 */
	private function requiredRefusal(StateFieldWrite $write): ?array {
		$state = $write->toState;
		if ($state === null) {
			return null;
		}

		$rules = $this->resolver->resolveFromAnnotation(annotation: $write->annotation, data: $write->newData, state: $state);
		return self::requiredRefusalFor(rules: $rules, write: $write);
	}//end requiredRefusal()

	/**
	 * The refusal the first required property the write leaves unanswered earns, or null.
	 *
	 * @param StateFieldRulesInterface $rules The rules of the state the object ends in.
	 * @param StateFieldWrite          $write The save; it ends in a state.
	 *
	 * @return array<string, mixed>|null The structured refusal, or null.
	 */
	private static function requiredRefusalFor(StateFieldRulesInterface $rules, StateFieldWrite $write): ?array {
		$property = (new RequiredFieldAnswers())->firstUnanswered(required: $rules->getRequired(), data: $write->newData);
		if ($property === null) {
			return null;
		}

		$state = (string)$write->toState;
		return [
			'code' => self::CODE_REQUIRED,
			'field' => $property,
			'state' => $state,
			'message' => ($rules->messageFor(property: $property) ?? sprintf('Field "%s" is required in state "%s".', $property, $state)),
		];
	}//end requiredRefusalFor()

	/**
	 * Record the refusal against the state's rule, for the run log.
	 *
	 * Only refusals are recorded. A transition condition is evaluated when a
	 * transition is attempted, so recording both its verdicts costs one row per
	 * transition; a state's field rules are evaluated on EVERY save, and
	 * recording the passes would put a row on the hot path of every write in
	 * the register to say that nothing happened. The question the run log
	 * answers for this kind is "why was my save refused", and that is what is
	 * written here.
	 *
	 * @param StateFieldSaveRun $run The save: the object being saved and the schema the rule is declared on.
	 * @param array<string, mixed> $refusal The refusal as reported.
	 *
	 * @return void
	 */
	private function record(StateFieldSaveRun $run, array $refusal): void {
		$slug = $run->slug();
		$state = (string)($refusal['state'] ?? '');
		if ($slug === '' || $state === '') {
			return;
		}

		try {
			$this->recordRefusal(run: $run, refusal: $refusal);
		} catch (Throwable $e) {
			// The run log is a courtesy on a decision already taken. Losing the
			// row must never turn a refusal into a 500.
			$this->platform->logger->warning(sprintf('State field rule run could not be recorded: %s', $e->getMessage()));
		}
	}//end record()

	/**
	 * Write the refusal to the run log, against its state's rule.
	 *
	 * @param StateFieldSaveRun $run The save: the object being saved and its schema, which has a slug.
	 * @param array<string, mixed> $refusal The refusal as reported; it names a state.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RuleDescriptor::idFor is the published
	 *   derivation of a rule id, and a rule id has no instance to derive it from.
	 */
	private function recordRefusal(StateFieldSaveRun $run, array $refusal): void {
		$slug = $run->slug();
		$object = $run->newObject;
		$this->platform->ruleRuns->record(
			subject: new RuleRunSubject(
				ruleId: RuleDescriptor::idFor(kind: RuleVocabulary::KIND_STATE_FIELD_RULE, schemaSlug: $slug, key: (string)$refusal['state']),
				schemaSlug: $slug,
				objectUuid: ($object->getUuid() ?? null),
				registerSlug: ($object->getRegister() ?? null)
			),
			trace: self::traceOf(refusal: $refusal)
		);
	}//end recordRefusal()

	/**
	 * The run log's trace of a refusal.
	 *
	 * @param array<string, mixed> $refusal The refusal as reported.
	 *
	 * @return RuleTrace The refused verdict, naming the field (or the condition's clause) and the message.
	 */
	private static function traceOf(array $refusal): RuleTrace {
		$operand = (string)($refusal['field'] ?? ($refusal['clause'] ?? ''));
		if (isset($refusal['unresolved']) === true) {
			// A named condition that could not be resolved: name it, not the lifecycle field.
			$operand = (string)($refusal['clause'] ?? $operand);
		}

		return new RuleTrace(
			verdict: RuleVocabulary::VERDICT_REFUSED,
			operand: $operand,
			message: (string)($refusal['message'] ?? '')
		);
	}//end traceOf()

	/**
	 * Look up the schema referenced by an object instance.
	 *
	 * @param ObjectEntity $object Object whose schema reference to resolve.
	 *
	 * @return Schema|null Resolved schema, or null on lookup failure.
	 */
	private function loadSchema(ObjectEntity $object): ?Schema {
		$schemaRef = $object->getSchema();
		if ($schemaRef === null || $schemaRef === '') {
			return null;
		}

		try {
			return $this->platform->schemaMapper->find($schemaRef, _multitenancy: false);
		} catch (Throwable $e) {
			$this->platform->logger->warning(
				sprintf('State field rule listener could not load schema "%s": %s', (string)$schemaRef, $e->getMessage())
			);
			return null;
		}
	}//end loadSchema()
}//end class
