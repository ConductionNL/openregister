<?php

/**
 * OpenRegister StateFieldRuleResolver
 *
 * Turns `x-openregister-lifecycle.states.<state>.fields` into the three flat
 * lists that apply to one object, for the user who asked.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Lifecycle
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

namespace OCA\OpenRegister\Service\Lifecycle;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\FieldRulesSourceInterface;
use OCA\OpenRegister\Service\Rules\ConditionDialect;
use OCA\OpenRegister\Service\Rules\ConditionEvaluation;
use OCA\OpenRegister\Service\Rules\NamedConditionEvaluator;
use OCA\OpenRegister\Service\Rules\NamedConditionLibrary;
use OCA\OpenRegister\Service\Rules\NamedConditionScope;
use OCP\IGroupManager;
use OCP\IUserSession;

/**
 * One reading of the state's field block, shared by every door.
 *
 * The render path, the save path and the published `@self.fieldRules` must
 * agree about which fields a state hides, freezes and demands, or a form is
 * refused for a rule it was never shown. They agree because they all ask this
 * class, and it answers from the declaration alone.
 *
 * **Admin is not exempt, and that is deliberate.** Property authorization is a
 * privilege grant, so an administrator bypasses it. A state field rule is not a
 * grant: it is the case type saying that a closed dossier's decision is frozen
 * and that closing without an outcome is not a dossier. An administrator who
 * bypassed it would write a record the case type says cannot exist. An author
 * who wants a rule to spare a role says so with `groups`, which is the axis
 * that exists for exactly that.
 *
 * @spec openspec/specs/row-field-level-security/spec.md
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) The branches are the declaration's
 *   tolerated shapes, not logic: three rule kinds, two spellings of a condition, two of a
 *   field list, four kinds of group clause, and the memo's one guard. Splitting them
 *   across classes would put the schema's grammar in two places, which is the drift the
 *   single-reading rule in the docblock above exists to prevent.
 */
class StateFieldRuleResolver implements StateFieldRuleResolverInterface, FieldRulesSourceInterface {

	/**
	 * The three rule kinds a state's `fields` block may declare.
	 *
	 * @var array<int, string>
	 */
	public const KINDS = ['hidden', 'readOnly', 'required'];

	/**
	 * Per-request memo of resolutions that do not read the object's data.
	 *
	 * @var array<string, StateFieldRules>
	 */
	private array $memo = [];

	/**
	 * Resolves `$condition` references in a `when` or block `condition`.
	 *
	 * @var NamedConditionEvaluator
	 */
	private readonly NamedConditionEvaluator $named;

	/**
	 * Constructor.
	 *
	 * @param IUserSession $userSession The session naming the user a rule is resolved for.
	 * @param IGroupManager $groupManager The group memberships a `groups` clause is tested against.
	 * @param ConditionDialect $dialect The evaluator for a rule's `when` condition, in either dialect.
	 * @param NamedConditionEvaluator|null $named The evaluator resolving named conditions; built over the
	 *                                            same dialect when not given.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public function __construct(
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groupManager,
		private readonly ConditionDialect $dialect,
		?NamedConditionEvaluator $named = null,
	) {
		$this->named = ($named ?? new NamedConditionEvaluator(dialect: $this->dialect, library: new NamedConditionLibrary()));
	}//end __construct()

	/**
	 * The lifecycle annotation of a schema, or null when it declares none.
	 *
	 * @param Schema $schema The schema to read.
	 *
	 * @return array<string, mixed>|null The annotation.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	#[\Override]
	public function annotationOf(Schema $schema): ?array {
		$configuration = ($schema->getConfiguration() ?? []);

		$annotation = ($configuration['x-openregister-lifecycle'] ?? null);
		if (self::isNonEmptyArray(value: $annotation) === false) {
			return null;
		}

		return $annotation;
	}//end annotationOf()

	/**
	 * Whether a value is an array with at least one entry.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool
	 */
	private static function isNonEmptyArray(mixed $value): bool {
		return is_array($value) === true && $value !== [];
	}//end isNonEmptyArray()

	/**
	 * The name of the lifecycle field, accepting the `property` alias.
	 *
	 * @param array<string, mixed> $annotation The lifecycle annotation.
	 *
	 * @return string The field name, empty when the annotation names none.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public function fieldOf(array $annotation): string {
		return (string)($annotation['field'] ?? ($annotation['property'] ?? ''));
	}//end fieldOf()

	/**
	 * The state an object is in, read off its own data.
	 *
	 * @param array<string, mixed> $annotation The lifecycle annotation.
	 * @param array<string, mixed> $data The object's data.
	 *
	 * @return string|null The state, or null when the object carries no value.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	#[\Override]
	public function stateOf(array $annotation, array $data): ?string {
		$field = $this->fieldOf(annotation: $annotation);
		if ($field === '') {
			return null;
		}

		$value = ($data[$field] ?? null);
		if (self::isNonEmptyString(value: $value) === false) {
			return null;
		}

		return $value;
	}//end stateOf()

	/**
	 * Whether a value is a string with at least one character.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool
	 */
	private static function isNonEmptyString(mixed $value): bool {
		return is_string($value) === true && $value !== '';
	}//end isNonEmptyString()

	/**
	 * The rules that apply to an object as it stands.
	 *
	 * @param Schema $schema The schema the object belongs to.
	 * @param array<string, mixed> $data The object's data.
	 * @param string|null $state The state to resolve for; defaults to the object's own.
	 *
	 * @return StateFieldRules The three lists, already decided.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	#[\Override]
	public function resolve(Schema $schema, array $data, ?string $state = null): StateFieldRules {
		$annotation = $this->scopedAnnotationOf(schema: $schema);
		if ($annotation === null) {
			return new StateFieldRules();
		}

		$state = $this->requestedState(annotation: $annotation, data: $data, state: $state);
		if ($state === null) {
			return new StateFieldRules();
		}

		// Per-request memo, per openregister ADR-009. The key is the triple the
		// answer depends on when no condition is declared: the schema, the state
		// and who is asking. A state whose rules DO read the object's data is
		// deliberately not cached: `@self.fieldRules` reports the rules that
		// apply to this object as it stands, and a memo across objects would
		// report the first object's.
		if ($this->isConditional(annotation: $annotation, state: $state) === true) {
			return $this->resolveFromAnnotation(annotation: $annotation, data: $data, state: $state);
		}

		return $this->memoisedRules(schema: $schema, annotation: $annotation, data: $data, state: $state);
	}//end resolve()

	/**
	 * The state asked for, else the one the object's data is in.
	 *
	 * @param array<string, mixed> $annotation The lifecycle annotation.
	 * @param array<string, mixed> $data       The object's data.
	 * @param string|null          $state      The state asked for, if any.
	 *
	 * @return string|null The state, or null when there is none.
	 */
	private function requestedState(array $annotation, array $data, ?string $state): ?string {
		return ($state ?? $this->stateOf(annotation: $annotation, data: $data));
	}//end requestedState()

	/**
	 * The rules of a state with no condition, memoised per schema, state and caller groups for the request.
	 *
	 * @param Schema               $schema     The schema.
	 * @param array<string, mixed> $annotation The lifecycle annotation.
	 * @param array<string, mixed> $data       The object's data.
	 * @param string               $state      The state.
	 *
	 * @return StateFieldRules
	 */
	private function memoisedRules(Schema $schema, array $annotation, array $data, string $state): StateFieldRules {
		$key = implode('|', [(string)$schema->getId(), $state, $this->groupsKey()]);
		return $this->memo[$key] ??= $this->resolveFromAnnotation(annotation: $annotation, data: $data, state: $state);
	}//end memoisedRules()

	/**
	 * The schema's lifecycle annotation with the schema's named conditions in scope, so a `when` naming one resolves.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return array<string, mixed>|null The annotation, or null when the schema declares none.
	 */
	private function scopedAnnotationOf(Schema $schema): ?array {
		$annotation = $this->annotationOf(schema: $schema);
		if ($annotation === null) {
			return null;
		}

		return NamedConditionScope::withLibrary(annotation: $annotation, configuration: $schema->getConfiguration());
	}//end scopedAnnotationOf()

	/**
	 * Whether a state's rules read the object's data at all.
	 *
	 * @param array<string, mixed> $annotation The lifecycle annotation.
	 * @param string $state The state to inspect.
	 *
	 * @return bool True when any rule of the state carries a condition.
	 */
	private function isConditional(array $annotation, string $state): bool {
		$block = $this->blockFor(annotation: $annotation, state: $state);
		if ($block === null) {
			return false;
		}

		if (($block['condition'] ?? null) !== null) {
			return true;
		}

		return self::hasConditionalFields(fields: ($block['fields'] ?? []));
	}//end isConditional()

	/**
	 * Whether a block's `fields` hold an entry with a `when` / `condition`.
	 *
	 * @param mixed $fields The block's `fields`.
	 *
	 * @return bool
	 */
	private static function hasConditionalFields(mixed $fields): bool {
		if (is_array($fields) === false) {
			return false;
		}

		foreach ($fields as $entries) {
			if (self::hasConditionalEntry(entries: $entries) === true) {
				return true;
			}
		}

		return false;
	}//end hasConditionalFields()

	/**
	 * Whether a list of field-rule entries holds one with a `when` / `condition`.
	 *
	 * @param mixed $entries The entries of one kind.
	 *
	 * @return bool
	 */
	private static function hasConditionalEntry(mixed $entries): bool {
		if (is_array($entries) === false) {
			return false;
		}

		foreach ($entries as $entry) {
			if (self::isConditionalEntry(entry: $entry) === true) {
				return true;
			}
		}

		return false;
	}//end hasConditionalEntry()

	/**
	 * Whether an entry carries a condition, as `when` or `condition`.
	 *
	 * @param mixed $entry The entry.
	 *
	 * @return bool
	 */
	private static function isConditionalEntry(mixed $entry): bool {
		return is_array($entry) === true && ($entry['when'] ?? ($entry['condition'] ?? null)) !== null;
	}//end isConditionalEntry()

	/**
	 * A stable key for the current user's group membership.
	 *
	 * @return string The key.
	 */
	private function groupsKey(): string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return '@anonymous';
		}

		$groups = $this->groupManager->getUserGroupIds($user);
		sort($groups);
		return ($user->getUID() . ':' . implode(',', $groups));
	}//end groupsKey()

	/**
	 * The rules that apply, read straight from an annotation.
	 *
	 * Separate from {@see self::resolve()} because the validator, the trial
	 * surface and the unit tests hold an annotation rather than a stored
	 * schema, and building a Schema entity to ask one question would put the
	 * mapper in the way of a pure decision.
	 *
	 * @param array<string, mixed> $annotation The lifecycle annotation.
	 * @param array<string, mixed> $data The object's data.
	 * @param string|null $state The state to resolve for; defaults to the object's own.
	 *
	 * @return StateFieldRules The three lists, already decided.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity) Each branch is one way the declaration
	 *   can legitimately say "nothing applies"; see the class docblock.
	 * @SuppressWarnings(PHPMD.NPathComplexity) Same reason.
	 */
	#[\Override]
	public function resolveFromAnnotation(array $annotation, array $data, ?string $state = null): StateFieldRules {
		$state = $this->requestedState(annotation: $annotation, data: $data, state: $state);
		if ($state === null) {
			return new StateFieldRules();
		}

		$block = $this->blockFor(annotation: $annotation, state: $state);
		if ($block === null) {
			return new StateFieldRules(state: $state);
		}

		$document = $this->document(data: $data, state: $state);

		return $this->rulesFromBlock(block: $block, evaluation: self::evaluationOf(annotation: $annotation, document: $document));
	}//end resolveFromAnnotation()

	/**
	 * The evaluation a state block's conditions run in: the object's condition
	 * document and the schema's named conditions, at the top level.
	 *
	 * @param array<string, mixed> $annotation The lifecycle annotation, carrying the named-condition library.
	 * @param array<string, mixed> $document   The condition document.
	 *
	 * @return ConditionEvaluation
	 */
	private static function evaluationOf(array $annotation, array $document): ConditionEvaluation {
		return new ConditionEvaluation(document: $document, library: NamedConditionScope::libraryOf(annotation: $annotation), depth: 0);
	}//end evaluationOf()

	/**
	 * The rules a state block yields for this object and caller.
	 *
	 * @param array<string, mixed> $block      The state's block.
	 * @param ConditionEvaluation  $evaluation The condition document (its `state` is the state the block
	 *                                         belongs to) and the schema's named conditions.
	 *
	 * @return StateFieldRules
	 */
	private function rulesFromBlock(array $block, ConditionEvaluation $evaluation): StateFieldRules {
		$state = $evaluation->document['state'];

		// The state block's own `condition` gates the whole block. It is the
		// condition `RuleInventoryService` publishes for a `stateFieldRule`, so
		// honouring it here is what keeps the operator's inventory honest: a
		// rule listed as conditional must actually be conditional.
		// A block whose `fields` is not a list yields no rules either.
		$fields = ($block['fields'] ?? []);
		if ($this->blockConditionHolds(block: $block, evaluation: $evaluation) === false || is_array($fields) === false) {
			return new StateFieldRules(state: $state);
		}

		[$resolved, $messages] = $this->collectFields(fields: $fields, evaluation: $evaluation);

		return new StateFieldRules(state: $state, fields: self::listsOf(resolved: $resolved), messages: $messages);
	}//end rulesFromBlock()

	/**
	 * The field lists of the resolved names, each in the order its fields were first listed.
	 *
	 * @param array{hidden: array<string, string>, readOnly: array<string, string>, required: array<string, string>} $resolved The names per kind.
	 *
	 * @return StateFieldLists
	 */
	private static function listsOf(array $resolved): StateFieldLists {
		return new StateFieldLists(
			hidden: array_values($resolved['hidden']),
			readOnly: array_values($resolved['readOnly']),
			required: array_values($resolved['required'])
		);
	}//end listsOf()

	/**
	 * Whether the block's own `condition` holds (a block without one always holds).
	 *
	 * @param array<string, mixed> $block      The state's block.
	 * @param ConditionEvaluation  $evaluation The condition document and the schema's named conditions.
	 *
	 * @return bool
	 */
	private function blockConditionHolds(array $block, ConditionEvaluation $evaluation): bool {
		$blockCondition = ($block['condition'] ?? null);
		return $blockCondition === null || $this->conditionHolds(node: $blockCondition, evaluation: $evaluation) === true;
	}//end blockConditionHolds()

	/**
	 * Whether a rule's condition holds, resolving named conditions.
	 *
	 * 🔴 A named condition that cannot be resolved counts as HOLDING here, and
	 * that is the closed direction for a field rule: the condition decides
	 * whether a field is hidden, frozen or required, so an unresolvable one
	 * keeps the restriction on rather than quietly lifting it. The schema save
	 * refuses an undeclared name (1.3b), so this is reached only by a schema
	 * stored before that check or written past the mapper.
	 *
	 * @param mixed               $node       The condition.
	 * @param ConditionEvaluation $evaluation The condition document and the schema's named conditions.
	 *
	 * @return bool True when it holds, or when a named condition in it cannot be resolved.
	 *
	 * @spec openspec/changes/rules-compose-read-transitions-and-time/specs/flow-engine/spec.md
	 */
	private function conditionHolds(mixed $node, ConditionEvaluation $evaluation): bool {
		return $this->named->holdsOrUnresolved(node: $node, evaluation: $evaluation);
	}//end conditionHolds()

	/**
	 * The fields each kind names for this caller and object, and the first message per field.
	 *
	 * @param array<string, mixed> $fields     The block's `fields`.
	 * @param ConditionEvaluation  $evaluation The condition document and the schema's named conditions.
	 *
	 * @return array{0: array<string, array<string, string>>, 1: array<string, string>} [fields by kind, messages].
	 */
	private function collectFields(array $fields, ConditionEvaluation $evaluation): array {
		$resolved = ['hidden' => [], 'readOnly' => [], 'required' => []];
		$messages = [];

		foreach (self::KINDS as $kind) {
			$entries = ($fields[$kind] ?? []);
			if (is_array($entries) === false) {
				continue;
			}

			[$resolved[$kind], $kindMessages] = $this->collectKind(entries: $entries, evaluation: $evaluation);
			// `+=` keeps the first message a field was given.
			$messages += $kindMessages;
		}

		return [$resolved, $messages];
	}//end collectFields()

	/**
	 * The field names one kind's entries apply to, with their messages.
	 *
	 * @param array<int|string, mixed> $entries    The kind's entries.
	 * @param ConditionEvaluation      $evaluation The condition document and named conditions.
	 *
	 * @return array{0: array<string, string>, 1: array<string, string>} The names (name => name) and messages by field.
	 */
	private function collectKind(array $entries, ConditionEvaluation $evaluation): array {
		$names    = [];
		$messages = [];
		foreach ($entries as $entry) {
			$applicable = $this->applicableFields(entry: $entry, evaluation: $evaluation);
			// `+=` keeps the first message a field was given, and a field already listed.
			$names    += array_combine($applicable, $applicable);
			$messages += self::messagesFor(entry: $entry, names: $applicable);
		}

		return [$names, $messages];
	}//end collectKind()

	/**
	 * The message an entry gives each of the fields it applies to.
	 *
	 * @param mixed              $entry The rule entry.
	 * @param array<int, string> $names The fields the entry applies to.
	 *
	 * @return array<string, string> Field to message; empty when the entry has no usable message.
	 */
	private static function messagesFor(mixed $entry, array $names): array {
		if ($names === []) {
			return [];
		}

		$message = ($entry['message'] ?? null);
		if (is_string($message) === false || $message === '') {
			return [];
		}

		return array_fill_keys($names, $message);
	}//end messagesFor()

	/**
	 * The state block, when the state declares one and it is switched on.
	 *
	 * @param array<string, mixed> $annotation The lifecycle annotation.
	 * @param string $state The state to read.
	 *
	 * @return array<string, mixed>|null The block, or null when there is none to apply.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public function blockFor(array $annotation, string $state): ?array {
		$states = ($annotation['states'] ?? []);
		if (is_array($states) === false) {
			return null;
		}

		return self::enabledBlock(states: $states, state: $state);
	}//end blockFor()

	/**
	 * A state's block when it is enabled, or null.
	 *
	 * @param array<string, mixed> $states The `states` block.
	 * @param string               $state  The state.
	 *
	 * @return array|null The block, or null when it is missing or disabled.
	 */
	private static function enabledBlock(array $states, string $state): ?array {
		$block = ($states[$state] ?? null);
		if (self::isEnabledBlock(block: $block) === false) {
			return null;
		}

		return $block;
	}//end enabledBlock()

	/**
	 * Whether a state block is a non-empty object that is not switched off.
	 *
	 * `enabled: false` is the switch `RuleEnablementService` writes. A
	 * resolver that ignored it would make the operator's off switch a
	 * silent no-op, which is worse than not having one.
	 *
	 * @param mixed $block The state's block.
	 *
	 * @return bool
	 */
	private static function isEnabledBlock(mixed $block): bool {
		if (is_array($block) === false || $block === []) {
			return false;
		}

		return ($block['enabled'] ?? true) !== false;
	}//end isEnabledBlock()

	/**
	 * The document a state rule's condition is evaluated against.
	 *
	 * @param array<string, mixed> $data The object's data.
	 * @param string $state The state being resolved.
	 *
	 * @return array<string, mixed> The evaluation document.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public function document(array $data, string $state): array {
		return [
			'object' => $data,
			'user' => ConditionUser::of(userSession: $this->userSession, groupManager: $this->groupManager),
			'state' => $state,
		];
	}//end document()

	/**
	 * The field names of one entry, when the entry applies to this user and object.
	 *
	 * @param mixed               $entry      The declared entry.
	 * @param ConditionEvaluation $evaluation The condition document and the schema's named conditions.
	 *
	 * @return array<int, string> The field names, empty when the entry does not apply.
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity) One branch per tolerated spelling of
	 *   `fields`, `field`, `when` and `condition`.
	 */
	private function applicableFields(mixed $entry, ConditionEvaluation $evaluation): array {
		if (is_array($entry) === false) {
			return [];
		}

		if ($this->appliesToUser(entry: $entry) === false) {
			return [];
		}

		if ($this->whenHolds(entry: $entry, evaluation: $evaluation) === false) {
			return [];
		}

		return self::entryFieldNames(entry: $entry);
	}//end applicableFields()

	/**
	 * Whether an entry's `when` / `condition` holds (an entry without one always holds).
	 *
	 * @param array<string, mixed> $entry      The rule entry.
	 * @param ConditionEvaluation  $evaluation The condition document and the schema's named conditions.
	 *
	 * @return bool
	 */
	private function whenHolds(array $entry, ConditionEvaluation $evaluation): bool {
		$when = ($entry['when'] ?? ($entry['condition'] ?? null));
		return $when === null || $this->conditionHolds(node: $when, evaluation: $evaluation) === true;
	}//end whenHolds()

	/**
	 * The non-empty field names an entry lists under `fields` (or `field`), one string or a list.
	 *
	 * @param array<string, mixed> $entry The rule entry.
	 *
	 * @return array<int, string>
	 */
	private static function entryFieldNames(array $entry): array {
		$names = ($entry['fields'] ?? ($entry['field'] ?? []));
		if (is_string($names) === true) {
			$names = [$names];
		}

		if (is_array($names) === false) {
			return [];
		}

		return self::nonEmptyStrings(values: $names);
	}//end entryFieldNames()

	/**
	 * The non-empty strings of a list, in order.
	 *
	 * @param array<int|string, mixed> $values The list.
	 *
	 * @return array<int, string>
	 */
	private static function nonEmptyStrings(array $values): array {
		$out = [];
		foreach ($values as $value) {
			if (is_string($value) === true && $value !== '') {
				$out[] = $value;
			}
		}

		return $out;
	}//end nonEmptyStrings()

	/**
	 * Whether an entry's `groups` clause covers the current user.
	 *
	 * An entry without `groups` applies to everyone, which is the declared
	 * contract and the reason a case type can freeze a field for the whole
	 * organisation in one line.
	 *
	 * @param array<string, mixed> $entry The declared entry.
	 *
	 * @return bool True when the entry applies.
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity) `groups` has four accepted forms and
	 *   two pseudo-groups; each is a branch, and each is a documented part of the contract.
	 * @SuppressWarnings(PHPMD.NPathComplexity) Same reason.
	 */
	private function appliesToUser(array $entry): bool {
		$groups = self::entryGroups(entry: $entry);
		if ($groups === null) {
			return true;
		}

		$admitting = $this->admittingGroups();
		foreach ($groups as $group) {
			if (is_string($group) === true && in_array($group, $admitting, true) === true) {
				return true;
			}
		}

		return false;
	}//end appliesToUser()

	/**
	 * The scoping groups that admit the caller: `public` always, `authenticated` when signed in, and the caller's own groups.
	 *
	 * @return array<int, string>
	 */
	private function admittingGroups(): array {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return ['public'];
		}

		return array_merge(['public', 'authenticated'], $this->groupManager->getUserGroupIds($user));
	}//end admittingGroups()

	/**
	 * The groups an entry is scoped to, or null when it applies to everyone.
	 *
	 * A missing, empty or unreadable (non-list, non-string) `groups` scopes the entry to no one in particular.
	 *
	 * @param array<string, mixed> $entry The rule entry.
	 *
	 * @return array<int|string, mixed>|null
	 */
	private static function entryGroups(array $entry): ?array {
		$groups = self::asGroupList(groups: ($entry['groups'] ?? null));
		if (self::isNonEmptyArray(value: $groups) === false) {
			return null;
		}

		return $groups;
	}//end entryGroups()

	/**
	 * A single group name as a one-entry list; anything else unchanged.
	 *
	 * @param mixed $groups The declared groups.
	 *
	 * @return mixed
	 */
	private static function asGroupList(mixed $groups): mixed {
		if (is_string($groups) === true) {
			return [$groups];
		}

		return $groups;
	}//end asGroupList()
}//end class
