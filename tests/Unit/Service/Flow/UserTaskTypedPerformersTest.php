<?php

/**
 * Who the step says it is asking, and when a wrong answer is refused.
 *
 * 🔴 THE LEGACY FIELDS MUST KEEP CONFIGURING A STEP. `candidateUsers`,
 * `candidateGroups` and `candidateRole` are a type system implemented as field
 * names, and they exist in stored flows across the fleet. Each is read as
 * candidates of its OWN type, so no stored document changes meaning and none
 * needs migrating.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-typed-principals/specs/flow-typed-principals/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\Nodes\UserTaskConfig;
use OCA\OpenRegister\Service\Flow\Nodes\UserTaskPerformers;
use OCA\OpenRegister\Service\Flow\Principal\IPrincipalResolver;
use OCA\OpenRegister\Service\Flow\Principal\PrincipalResolverRegistry;
use OCA\OpenRegister\Service\Flow\Principal\RegisterPrincipalResolversEvent;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Task\TaskFormReader;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\OpenRegister\Service\Task\TaskFormSources;
use OCP\App\IAppManager;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use UnexpectedValueException;

/**
 * A resolver that simply exists, so a type is known.
 */
class KnownTypeResolver implements IPrincipalResolver {

	/**
	 * Constructor.
	 *
	 * @param string $type The type it answers for.
	 */
	public function __construct(private readonly string $type) {

	}//end __construct()

	/**
	 * The type.
	 *
	 * @return string The type.
	 */
	public function type(): string {
		return $this->type;
	}//end type()

	/**
	 * Nobody in particular.
	 *
	 * @param string $id The id.
	 *
	 * @return array<int, string> Always empty.
	 */
	public function resolve(string $id): array {
		return [];
	}//end resolve()
}//end class

/**
 * The typed half of {@see UserTaskConfig}.
 */
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\UserTaskConfig::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\UserTaskPerformers::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Principal\PrincipalReference::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Principal\PrincipalResolverRegistry::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Principal\RegisterPrincipalResolversEvent::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowAdvanceBudget::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskForm::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskFormReader::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormDestinationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\TaskConfigCommon::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\UserTaskHooks::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskFormFields::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskFormSources::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\UserTaskAgentRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormDestinationAccessFindings::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormFieldValueFindings::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormRequiredFindings::class)]
final class UserTaskTypedPerformersTest extends TestCase {

	/**
	 * A config reader that knows `user`, `group` and `position`.
	 *
	 * @param array<int, string> $types The known types.
	 *
	 * @return UserTaskConfig The reader.
	 */
	private function configReader(array $types = ['user', 'group', 'position']): UserTaskConfig {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static function (string $text, array $params = []): string {
				// vsprintf understands `%1$s` positionally, which is exactly
				// what IL10N::t() does; rewriting them to `%s` first turns two
				// references to one argument into two arguments.
				if ($params === []) {
					return $text;
				}

				return vsprintf($text, $params);
			}
		);

		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			static function (Event $event) use ($types): void {
				if (($event instanceof RegisterPrincipalResolversEvent) === false) {
					return;
				}

				foreach ($types as $type) {
					$event->registerResolver(new KnownTypeResolver($type));
				}
			}
		);

		return new UserTaskConfig(l10n: $l10n, forms: $this->formReader());
	}//end configReader()

	/**
	 * The performer questions, over a registry that knows the given types.
	 *
	 * 🔑 THE TYPE REFUSAL LIVES HERE, NOT ON THE CONFIG READER. Every question
	 * about WHO a step asks is one class's business — whether their type is
	 * known, whether anybody holds them, and how an agent is asked — and the
	 * reader's job is to read fields.
	 *
	 * @param array<int, string> $types The known types.
	 *
	 * @return UserTaskPerformers The performer questions.
	 */
	private function performers(array $types = ['user', 'group', 'position']): UserTaskPerformers {
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			static function (Event $event) use ($types): void {
				if (($event instanceof RegisterPrincipalResolversEvent) === false) {
					return;
				}

				foreach ($types as $type) {
					$event->registerResolver(new KnownTypeResolver($type));
				}
			}
		);

		return new UserTaskPerformers(config: $this->configReader(), hooks: new \OCA\OpenRegister\Service\Flow\Nodes\UserTaskHooks(principals: new PrincipalResolverRegistry($dispatcher, $this->createMock(LoggerInterface::class))));
	}//end performers()

	/**
	 * The l10n double the refusal is worded through.
	 *
	 * @return IL10N The double.
	 */
	private function l10n(): IL10N {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static function (string $text, array $params = []): string {
				if ($params === []) {
					return $text;
				}

				return vsprintf($text, $params);
			}
		);

		return $l10n;
	}//end l10n()

	/**
	 * A form reader that reads a real form.
	 *
	 * ⚠️ `TaskForm` is FINAL, so PHPUnit cannot generate a return value for
	 * `fromConfig()` and the auto-stub throws. The real reader is used instead:
	 * it has no collaborators, and a step with no form declaration passes
	 * validation, which is exactly the shape these tests want.
	 *
	 * @return TaskFormReader The reader.
	 */
	private function formReader(): TaskFormReader {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new TaskFormReader(
			new TaskFormSources($this->createMock(SchemaMapper::class), $this->createMock(TransitionEngine::class)),
			$this->createMock(IAppManager::class),
			$l10n
		);
	}//end formReader()

	/**
	 * The performers a config names, as `type:id` strings.
	 *
	 * @param array<string, mixed> $config The step configuration.
	 *
	 * @return array<int, string> The references.
	 */
	private function performersOf(array $config): array {
		return array_map(
			static fn ($r): string => (string)$r,
			$this->configReader()->performers(config: $config)
		);
	}//end performersOf()

	/**
	 * 🔴 THE THREE LEGACY FIELDS STILL CONFIGURE A STEP, EACH AS ITS OWN TYPE.
	 *
	 * @return void
	 */
	public function testTheLegacyCandidateFieldsAreReadAsTheirOwnTypes(): void {
		$performers = $this->performersOf(
			[
				'candidateUsers' => ['alice'],
				'candidateGroups' => ['bezwaar'],
				'candidateRole' => 'college',
			]
		);

		// `candidateRole` is a GROUP: the pre-typed guard resolved it through
		// `isInGroup()`, so any other reading moves who may answer.
		$this->assertSame(['user:alice', 'group:bezwaar', 'group:college'], $performers);
	}//end testTheLegacyCandidateFieldsAreReadAsTheirOwnTypes()

	/**
	 * A bare assignee is a user, and a typed one keeps its type.
	 *
	 * @return void
	 */
	public function testAnAssigneeIsReadInBothSpellings(): void {
		$this->assertSame(['user:jdoe'], $this->performersOf(['assignee' => 'jdoe']));
		$this->assertSame(
			['position:chair'],
			$this->performersOf(['assignee' => ['type' => 'position', 'id' => 'chair']])
		);
	}//end testAnAssigneeIsReadInBothSpellings()

	/**
	 * One `candidates` field expresses what three fields did, and may mix.
	 *
	 * @return void
	 */
	public function testOneCandidatesFieldMixesTypes(): void {
		$this->assertSame(
			['user:alice', 'group:bezwaar', 'position:chair'],
			$this->performersOf(
				[
					'candidates' => [
						'alice',
						['type' => 'group', 'id' => 'bezwaar'],
						['type' => 'position', 'id' => 'chair'],
					],
				]
			)
		);
	}//end testOneCandidatesFieldMixesTypes()

	/**
	 * 🔴 AN UNKNOWN TYPE IS REFUSED WHEN THE STEP IS SAVED, NAMING BOTH.
	 *
	 * The author is at the keyboard and the field is on screen; this is the
	 * only moment the person who can fix it is looking.
	 *
	 * @return void
	 */
	public function testAnUnknownTypeIsRefusedAtSaveNamingTypeAndId(): void {
		try {
			$this->performers()->refuseUnknownTypes(
				config: [
					'title' => 'Approve it',
					'assignee' => ['type' => 'gremium', 'id' => 'bezwaarcommissie'],
				],
				l10n: $this->l10n()
			);
			$this->fail('an unknown principal type should be refused');
		} catch (UnexpectedValueException $e) {
			$this->assertStringContainsString('gremium', $e->getMessage());
			$this->assertStringContainsString('bezwaarcommissie', $e->getMessage());
		}
	}//end testAnUnknownTypeIsRefusedAtSaveNamingTypeAndId()

	/**
	 * 🔴 A KNOWN TYPE THAT RESOLVES TO NOBODY IS *NOT* REFUSED AT SAVE.
	 *
	 * An empty resolution is a fact about the instance and it changes: a
	 * committee with no members today has members next week. Refusing the SAVE
	 * would make the flow unauthorable for a reason that has nothing to do with
	 * the flow. It fails when the task is created, where somebody actually
	 * needs to be found.
	 *
	 * @return void
	 */
	public function testAKnownTypeThatResolvesToNobodyStillSaves(): void {
		// `KnownTypeResolver` deliberately resolves to nobody.
		$refusal = $this->refusalOf(
			fn () => $this->performers()->refuseUnknownTypes(
				config: ['title' => 'Approve it', 'assignee' => ['type' => 'position', 'id' => 'vacant']],
				l10n: $this->l10n()
			)
		);

		// Pair: testAnUnknownTypeIsRefusedAtSaveNamingTypeAndId, an unregistered type.
		$this->assertNull($refusal, 'a known type with no holders today refused the save');
	}//end testAKnownTypeThatResolvesToNobodyStillSaves()

	/**
	 * With no registry, nothing is refused.
	 *
	 * An instance that cannot say which types exist must not decide that none
	 * of them do — that would refuse every typed flow on a container-less path.
	 *
	 * @return void
	 */
	public function testWithoutARegistryNoTypeIsRefused(): void {
		$refusal = $this->refusalOf(
			fn () => (new UserTaskPerformers(config: $this->configReader()))->refuseUnknownTypes(
				config: ['title' => 'Approve it', 'assignee' => ['type' => 'gremium', 'id' => 'bezwaar']],
				l10n: $this->l10n()
			)
		);

		// Pair: testAnUnknownTypeIsRefusedAtSaveNamingTypeAndId, the same type with a registry.
		$this->assertNull($refusal, 'a type was refused without a registry to judge it');
	}//end testWithoutARegistryNoTypeIsRefused()

	/**
	 * A typed assignee counts as naming a performer.
	 *
	 * A `{type, id}` map casts to the string "Array", which is non-empty — so a
	 * string test would call it named for the wrong reason, and would stop
	 * doing so the moment the shape changed.
	 *
	 * @return void
	 */
	public function testATypedAssigneeCountsAsAPerformer(): void {
		$config = ['title' => 'Approve it', 'assignee' => ['type' => 'position', 'id' => 'chair']];

		// Pair: testAStepNamingNobodyIsStillRefused drops the assignee.
		$this->assertNull($this->refusalOf(fn () => $this->configReader()->validate($config)));
		$this->assertNull(
			$this->refusalOf(fn () => $this->performers()->refuseUnknownTypes(config: $config, l10n: $this->l10n()))
		);
		$this->assertSame(['position:chair'], $this->performersOf($config));
	}

	/**
	 * Run a save-time check and return its refusal, or null when it let the step through.
	 *
	 * @param callable $check The check.
	 *
	 * @return UnexpectedValueException|null The refusal.
	 */
	private function refusalOf(callable $check): ?UnexpectedValueException {
		try {
			$check();
		} catch (UnexpectedValueException $refusal) {
			return $refusal;
		}

		return null;
	}//end refusalOf()//end testATypedAssigneeCountsAsAPerformer()

	/**
	 * A step naming nobody at all is still refused.
	 *
	 * @return void
	 */
	public function testAStepNamingNobodyIsStillRefused(): void {
		$this->expectException(UnexpectedValueException::class);

		$this->configReader()->validate(['title' => 'Approve it']);
	}//end testAStepNamingNobodyIsStillRefused()

	/**
	 * 🔴 A TYPED ASSIGNEE IS NEVER FLATTENED INTO THE STRING "Array".
	 *
	 * Casting a `{type, id}` map to a string yields the literal "Array", and
	 * that string was written into the task row and into the run's resume slot.
	 * The answer guard reads a bare string as the old "uid OR group" union,
	 * matches "Array" against no uid and no group, and leaves the task
	 * answerable by NOBODY — the exact silence this capability exists to
	 * remove, reintroduced by a cast.
	 *
	 * @return void
	 */
	public function testATypedAssigneeIsNotFlattenedIntoTheWordArray(): void {
		$config = ['title' => 'Approve it', 'assignee' => ['type' => 'group', 'id' => 'bezwaar']];

		$this->assertSame('group:bezwaar', $this->configReader()->assignee(config: $config));
	}//end testATypedAssigneeIsNotFlattenedIntoTheWordArray()

	/**
	 * 🔑 `type:id` IS WHAT THE TASK ROW HOLDS, so the inbox can predicate on it
	 * in the datastore. The resolver decides authorisation, not listing: an
	 * inbox that resolved a reference per row would resolve it a hundred times
	 * a page.
	 *
	 * @return void
	 */
	public function testASingleTypedAssigneeIsRenderedAsTypeAndId(): void {
		$this->assertSame(
			'user:alice',
			$this->configReader()->assignee(
				config: ['title' => 'Approve it', 'assignee' => ['type' => 'user', 'id' => 'alice']]
			)
		);
	}//end testASingleTypedAssigneeIsRenderedAsTypeAndId()

	/**
	 * 🔴 SEVERAL REFERENCES ARE NOT AN ASSIGNEE, THEY ARE CANDIDATES.
	 *
	 * The column holds one value. Picking one of several would silently drop
	 * the others and assign the task to whichever happened to be first, so the
	 * column stays empty and the task pools.
	 *
	 * @return void
	 */
	public function testSeveralTypedReferencesLeaveTheTaskPooled(): void {
		$this->assertSame(
			'',
			$this->configReader()->assignee(
				config: [
					'title' => 'Approve it',
					'assignee' => [
						['type' => 'user', 'id' => 'alice'],
						['type' => 'group', 'id' => 'bezwaar'],
					],
				]
			)
		);
	}//end testSeveralTypedReferencesLeaveTheTaskPooled()

	/**
	 * 🔑 THE SLOT KEEPS THE REFERENCE'S SHAPE, because the shape is the meaning.
	 *
	 * `FlowRunAssignee::mayAnswer()` reads a bare string as the wider union and
	 * a typed reference as exactly what it says. Flattening either one here
	 * would take that decision away from the only place that can make it.
	 *
	 * @return void
	 */
	public function testTheSlotKeepsATypedReferencesShape(): void {
		$typed = ['type' => 'group', 'id' => 'bezwaar'];

		$this->assertSame(
			$typed,
			$this->configReader()->assigneeValue(config: ['title' => 'Approve it', 'assignee' => $typed])
		);
	}//end testTheSlotKeepsATypedReferencesShape()

	/**
	 * A bare string assignee still reads as itself, trimmed.
	 *
	 * The anti-widening control: every stored flow on every instance names a
	 * performer by bare string, and none of them may change meaning.
	 *
	 * @return void
	 */
	public function testABareStringAssigneeIsUnchanged(): void {
		$config = ['title' => 'Approve it', 'assignee' => '  alice  '];

		$this->assertSame('alice', $this->configReader()->assignee(config: $config));
		$this->assertSame('alice', $this->configReader()->assigneeValue(config: $config));
	}//end testABareStringAssigneeIsUnchanged()
}//end class
