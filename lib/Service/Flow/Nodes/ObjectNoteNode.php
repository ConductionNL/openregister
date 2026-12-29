<?php

/**
 * The "Add a note" flow node: writes a note on the object of each item.
 *
 * AS THE RUN'S IDENTITY
 * ---------------------
 * The step acts as `runAs`, else the person who triggered the run, and needs
 * the right to update each object it writes on: a note is part of the record.
 * A note may be filed under another account (`author`), for a note copied from
 * a system where somebody else wrote it, but only when the run acts as an
 * administrator or holds `noteAs` on the object (ObjectNoteAsRights): putting
 * words in a colleague's mouth is not a right an ordinary flow author holds.
 *
 * IDEMPOTENT ON REQUEST
 * ---------------------
 * A sync runs the same items again. With `dedupe: externalId` a note whose
 * source id the object already carries is skipped; with `dedupe: message` a
 * note whose text is already there is. Each item leaves with `_note.outcome`
 * `created` or `present`.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Kernel\Contracts\Value\NoteAuthor;
use OCA\OpenRegister\Service\Flow\FlowItemOptions;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigForm;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigKeys;
use OCA\OpenRegister\Service\Flow\IFlowNodeTaxonomy;
use OCA\OpenRegister\Service\Flow\IFlowWriteSimulation;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\WorkflowEngine\IManager;
use RuntimeException;
use UnexpectedValueException;

/**
 * Writes a note on the object of each item, optionally skipping notes already there.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) ObjectStepTarget is a stateless helper over its arguments.
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) A node names its form, items, call, rights and note value types.
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
 */
class ObjectNoteNode implements
	IFlowNode,
	IFlowNodeConfigKeys,
	IFlowNodeConfigForm,
	IFlowNodeTaxonomy,
	ObjectNoteNodeInterface,
	IFlowWriteSimulation
{

	/**
	 * The step type this node answers to.
	 *
	 * @var string
	 */
	public const TYPE = 'openregister.object-note';

	/**
	 * The dedupe modes.
	 *
	 * @var array<int, string>
	 */
	public const DEDUPE = ['none', 'externalId', 'message'];

	/**
	 * The note visibilities a step may ask for.
	 *
	 * @var array<int, string>
	 */
	public const VISIBILITIES = ['internal', 'public'];

	/**
	 * What to do with an author that is no enabled account.
	 *
	 * @var array<int, string>
	 */
	public const UNKNOWN_AUTHOR = ['refuse', 'external'];

	/**
	 * Translations.
	 *
	 * @var IL10N
	 */
	private readonly IL10N $l10n;

	/**
	 * For the palette icon.
	 *
	 * @var IURLGenerator
	 */
	private readonly IURLGenerator $urls;

	/**
	 * Constructor.
	 *
	 * @param ObjectStepRights     $rights       Scopes the work to the run identity and refuses objects it may not update.
	 * @param FlowRunActor         $people       Resolves the run identity and a note's author.
	 * @param ObjectNoteWriters    $writers      Lists and writes notes, and records written notes on the timeline.
	 * @param FlowNodePresentation $presentation Translations and the palette icon.
	 */
	public function __construct(
		private readonly ObjectStepRights $rights,
		private readonly FlowRunActor $people,
		private readonly ObjectNoteWriters $writers,
		FlowNodePresentation $presentation,
	) {
		$this->l10n = $presentation->l10n;
		$this->urls = $presentation->urls;
	}//end __construct()

	/**
	 * The step type.
	 *
	 * @return string The node id.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
	 */
	#[\Override]
	public function getId(): string {
		return self::TYPE;
	}//end getId()

	/**
	 * The palette label.
	 *
	 * @return string The display name.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
	 */
	#[\Override]
	public function getDisplayName(): string {
		return $this->l10n->t('Add a note');
	}//end getDisplayName()

	/**
	 * The palette description.
	 *
	 * @return string The description.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
	 */
	#[\Override]
	public function getDescription(): string {
		return $this->l10n->t('Write a note on the object. A note copied from another system can skip itself when the object already has it.');
	}//end getDescription()

	/**
	 * The palette icon.
	 *
	 * @return string The icon path.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
	 */
	#[\Override]
	public function getIcon(): string {
		return $this->urls->imagePath('core', 'actions/comment.svg');
	}//end getIcon()

	/**
	 * Available in both flow scopes, as the object-write node is.
	 *
	 * @param int $scope The workflow engine scope.
	 *
	 * @return bool True when available.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
	 */
	#[\Override]
	public function isAvailableForScope(int $scope): bool {
		return in_array($scope, [IManager::SCOPE_ADMIN, IManager::SCOPE_USER], true);
	}//end isAvailableForScope()

	/**
	 * Top-level configuration keys.
	 *
	 * @return array<int, string> The keys.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
	 */
	#[\Override]
	public function configKeys(): array {
		return [
			'uuid', 'message', 'visibility', 'externalId', 'dedupe', 'author',
			'authorName', 'unknownAuthor', 'sourceSystem', 'sourceUrl', 'sourceVersion', 'metadata', 'createdAt', 'failFast',
			'sourceVisibility', 'visibilityMap', 'adopt', 'adoptAuthor', 'adoptText', 'sync', 'deleted',
		];
	}//end configKeys()

	/**
	 * The editor form.
	 *
	 * @return array<int, array<string, mixed>> The fields.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
	 */
	#[\Override]
	public function configForm(): array {
		return [...$this->targetFields(), ...$this->dedupeFields(), ...$this->syncFields()];
	}//end configForm()

	/**
	 * The form fields for the object, the text and the visibility of the note.
	 *
	 * @return array<int, array<string, mixed>> The fields.
	 */
	private function targetFields(): array {
		return [
			$this->textField(
				key: 'uuid',
				label: $this->l10n->t('Object')
			) + ['help' => $this->l10n->t('Which object gets the note. Leave empty for the object the step receives.')],
			$this->textField(
				key: 'message',
				label: $this->l10n->t('Note')
			) + ['help' => $this->l10n->t('The text of the note. It can use fields of the item, such as {{body}}.'), 'required' => true],
			$this->visibilityField(),
		];
	}//end targetFields()

	/**
	 * The form field that says who may see the note.
	 *
	 * @return array<string, mixed> The field.
	 */
	private function visibilityField(): array {
		return $this->choiceField(
			key: 'visibility',
			label: $this->l10n->t('Visibility'),
			options: ['internal' => $this->l10n->t('Internal (default)'), 'public' => $this->l10n->t('Public')]
		);
	}//end visibilityField()

	/**
	 * The form fields for the source id, the dedupe and the author.
	 *
	 * @return array<int, array<string, mixed>> The fields.
	 */
	private function dedupeFields(): array {
		return [
			$this->textField(
				key: 'externalId',
				label: $this->l10n->t('Source id')
			) + ['help' => $this->l10n->t('Optional. The id the note has in the system it is copied from, such as {{comment.id}}.')],
			$this->dedupeField(),
			$this->textField(
				key: 'author',
				label: $this->l10n->t('Author')
			) + ['help' => $this->l10n->t('Optional. The account the note is filed under. Only a flow that runs as an administrator, '
					. 'or as an account holding noteAs on the object, may set it. Empty: the account the flow runs as.')],
		];
	}//end dedupeFields()

	/**
	 * The form field that says which notes already on the object are not posted again.
	 *
	 * @return array<string, mixed> The field.
	 */
	private function dedupeField(): array {
		return $this->choiceField(
			key: 'dedupe',
			label: $this->l10n->t('Skip notes already there'),
			options: [
				'none' => $this->l10n->t('Never (default)'),
				'externalId' => $this->l10n->t('When the object has a note with the same source id'),
				'message' => $this->l10n->t('When the object has a note with the same text'),
			]
		);
	}//end dedupeField()

	/**
	 * The form fields for a note copied from another system.
	 *
	 * @return array<int, array<string, mixed>> The fields.
	 */
	private function syncFields(): array {
		$text = ($this->sourceLabels() + $this->copyLabels());
		$fields = [];
		foreach ($text as $key => [$label, $help]) {
			$fields[] = $this->textField(key: $key, label: $label) + ['help' => $help];
		}

		return [...$fields, ...$this->syncChoices()];
	}//end syncFields()

	/**
	 * The select fields for adoption and for an author without an account.
	 *
	 * @return array<int, array<string, mixed>> The fields.
	 */
	private function syncChoices(): array {
		return [$this->adoptChoice(), $this->unknownAuthorChoice()];
	}//end syncChoices()

	/**
	 * The select field for adopting notes without a source id.
	 *
	 * @return array<string, mixed> The field.
	 */
	private function adoptChoice(): array {
		return $this->choiceField(
			key: 'adopt',
			label: $this->l10n->t('Existing notes without a source id'),
			options: [
				'' => $this->l10n->t('Leave them (default)'),
				'true' => $this->l10n->t('Link the one note with the same text, else write a new note'),
				'only' => $this->l10n->t('Only link the one note with the same text; write nothing'),
			]
		);
	}//end adoptChoice()

	/**
	 * The select field for an author without an account.
	 *
	 * @return array<string, mixed> The field.
	 */
	private function unknownAuthorChoice(): array {
		return $this->choiceField(
			key: 'unknownAuthor',
			label: $this->l10n->t('Author without an account'),
			options: ['refuse' => $this->l10n->t('Fail the item (default)'), 'external' => $this->l10n->t('Write the note under the author\'s name')]
		);
	}//end unknownAuthorChoice()

	/**
	 * Label and help of the form fields that describe the source.
	 *
	 * @return array<string, array{0: string, 1: string}> Config key => [label, help].
	 */
	private function sourceLabels(): array {
		return [
			'sourceSystem' => [$this->l10n->t('Source system'), $this->l10n->t('Optional. The name of the system the note is copied from.')],
			'sourceUrl' => [$this->l10n->t('Source link'), $this->l10n->t('Optional. A link to the comment in that system.')],
			'sourceVersion' => [
				$this->l10n->t('Source version'),
				$this->l10n->t('Optional. The comment\'s version or last change there, such as {{comment.updated}}.'),
			],
		];
	}//end sourceLabels()

	/**
	 * Label and help of the form fields that describe the copied comment.
	 *
	 * @return array<string, array{0: string, 1: string}> Config key => [label, help].
	 */
	private function copyLabels(): array {
		return [
			'createdAt' => [$this->l10n->t('Written at'), $this->l10n->t('Optional. When the comment was written there; the note keeps that time.')],
			'authorName' => [$this->l10n->t('Author name'), $this->l10n->t('Optional. The name shown for an author without an account here.')],
			'sourceVisibility' => [
				$this->l10n->t('Source visibility'),
				$this->l10n->t('Optional. The comment\'s visibility there, looked up in the visibility map.'),
			],
		];
	}//end copyLabels()

	/**
	 * A select field of the form.
	 *
	 * @param string                $key     The config key.
	 * @param string                $label   The label.
	 * @param array<string, string> $options Value => label.
	 *
	 * @return array<string, mixed> The field.
	 */
	private function choiceField(string $key, string $label, array $options): array {
		$choices = [];
		foreach ($options as $value => $text) {
			$choices[] = ['value' => $value, 'label' => $text];
		}

		return ['key' => $key, 'label' => $label, 'type' => 'select', 'options' => $choices];
	}//end choiceField()

	/**
	 * A text field of the form; the caller adds its help text.
	 *
	 * @param string $key   The config key.
	 * @param string $label The label.
	 *
	 * @return array<string, mixed> The field.
	 */
	private function textField(string $key, string $label): array {
		return ['key' => $key, 'label' => $label, 'type' => 'text'];
	}//end textField()

	/**
	 * Refuse a configuration the run could not act on.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When the configuration cannot be run.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
	 */
	#[\Override]
	public function validateConfig(array $config): void {
		if (is_string($config['message'] ?? null) === false || trim($config['message']) === '') {
			throw new UnexpectedValueException($this->l10n->t('A note step needs the text of the note.'));
		}

		$this->validateDedupe(config: $config);
		(new ObjectNoteSyncConfig(l10n: $this->l10n))->validate(config: $config);
	}//end validateConfig()

	/**
	 * Refuse an unknown dedupe, and a dedupe by source id without the id.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When the dedupe cannot be run.
	 */
	private function validateDedupe(array $config): void {
		$dedupe = (string)($config['dedupe'] ?? 'none');
		if (in_array($dedupe, self::DEDUPE, true) === false) {
			throw new UnexpectedValueException($this->l10n->t('"dedupe" is one of: %s.', [implode(', ', self::DEDUPE)]));
		}

		if ($dedupe === 'externalId' && trim((string)($config['externalId'] ?? '')) === '') {
			throw new UnexpectedValueException($this->l10n->t('A note step that skips by source id needs "externalId".'));
		}
	}//end validateDedupe()

	/**
	 * Write each item's note as the run identity; every item leaves with `_note`.
	 *
	 * @param FlowNodeCall $call The input items, the step configuration and the run context.
	 *
	 * @return array The items, each with `_note: {outcome, noteId}`.
	 *
	 * @throws UnexpectedValueException When the configuration cannot be run.
	 * @throws RuntimeException When the run has no identity, or a note cannot be written.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
	 */
	public function execute(FlowNodeCall $call): array {
		$items = $this->noteItems(call: $call, mode: ObjectNotePosting::WRITE);
		(new ObjectNoteWriteOutcome())->report(items: $items, context: $call->context);

		return $items;
	}//end execute()

	/**
	 * What each item's note would do, without writing: every item leaves with `_note` and `_write`.
	 *
	 * @param FlowNodeCall $call The input items, the step configuration and the run context.
	 *
	 * @return array The items, each with `_note: {outcome, noteId}` and the matching `_write` record.
	 *
	 * @throws UnexpectedValueException When the configuration cannot be run.
	 * @throws RuntimeException When the run has no identity.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-dry-run-reports-what-a-note-step-would-do-req-syn-011
	 */
	#[\Override]
	public function simulate(FlowNodeCall $call): array {
		$outcomes = new ObjectNoteWriteOutcome();

		return array_map(
			static fn (array $item): array => $outcomes->marked(item: $item),
			$this->noteItems(call: $call, mode: ObjectNotePosting::SIMULATE)
		);
	}//end simulate()

	/**
	 * Post, or in a dry run decide, each item's note as the run identity.
	 *
	 * @param FlowNodeCall $call The input items, the step configuration and the run context.
	 * @param string       $mode ObjectNotePosting::WRITE, or ::SIMULATE in a dry run.
	 *
	 * @return array The items, each with `_note`.
	 *
	 * @throws UnexpectedValueException When the configuration cannot be run.
	 * @throws RuntimeException When the run has no identity, or a note cannot be written.
	 */
	private function noteItems(FlowNodeCall $call, string $mode): array {
		if ($call->items === []) {
			return [];
		}

		$this->validateConfig(config: $call->config);
		$actor = $this->people->user(context: $call->context, l10n: $this->l10n);
		$step  = new ObjectNoteStep(call: $call, actor: $actor);

		$step->writing(
			posting: new ObjectNotePosting(notes: $this->writers->notes, mode: $mode),
			recorder: new ObjectNoteRecorder(timeline: $this->writers->timeline, mode: $mode)
		);

		return $this->rights->runAs($actor, fn (): array => $this->postAll(items: $call->items, step: $step));
	}//end noteItems()

	/**
	 * Every item with its note's outcome under `_note`.
	 *
	 * @param array          $items The input items.
	 * @param ObjectNoteStep $step  The step.
	 *
	 * @return array The items.
	 */
	private function postAll(array $items, ObjectNoteStep $step): array {
		$out = [];
		foreach ($items as $index => $item) {
			$json          = ObjectStepTarget::jsonOf(item: $item);
			$json['_note'] = $this->itemNote(json: $json, step: $step->at(index: (string)$index));
			$out[]         = FlowItems::item(json: $json, options: new FlowItemOptions(fromItemIndex: (int)$index));
		}

		return $out;
	}//end postAll()

	/**
	 * Write one item's note; a note that cannot be written fails its item, or the run with `failFast`.
	 *
	 * @param array          $json The item's JSON.
	 * @param ObjectNoteStep $step The step's call, run identity and posting, at this item.
	 *
	 * @return array{outcome: string, noteId?: int|null, reason?: string} The outcome.
	 *
	 * @throws RuntimeException When the object may not be changed, or a note fails a `failFast` step.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
	 */
	private function itemNote(array $json, ObjectNoteStep $step): array {
		try {
			$note = (new ObjectNoteRequest(config: $step->call->config, l10n: $this->l10n))->noteOf(json: $json, index: $step->index);
		} catch (RuntimeException $failure) {
			return $step->failed(failure: $failure);
		}

		$uuid = (string)$note['uuid'];
		$this->requireUpdateOnce(uuid: $uuid, step: $step);
		$note = $this->withStepModes(note: $note, config: $step->call->config);
		try {
			$outcome = $step->posting->post(note: $note, author: fn (): NoteAuthor => $this->authorOf(json: $json, uuid: $uuid, step: $step));
			return $step->recorder->recorded(objectUuid: $uuid, outcome: $outcome);
		} catch (RuntimeException $failure) {
			return $step->failed(failure: $failure);
		}
	}//end itemNote()

	/**
	 * The note with the step's `dedupe`, `adopt`, `adoptAuthor` and `sync` modes.
	 *
	 * @param array $note   The note.
	 * @param array $config The step configuration.
	 *
	 * @return array The note with its modes.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-sync-brings-a-synced-notes-text-in-line-with-its-source-req-syn-007
	 */
	private function withStepModes(array $note, array $config): array {
		$note['dedupe']      = (string)($config['dedupe'] ?? 'none');
		$note['adopt']       = (new ObjectNoteSyncConfig(l10n: $this->l10n))->adoptMode(config: $config);
		$note['sync']        = (($config['sync'] ?? false) === true);
		$note['adoptAuthor'] = (($config['adoptAuthor'] ?? false) === true);

		return $note;
	}//end withStepModes()

	/**
	 * Refuse, once per object, an object the run identity may not update.
	 *
	 * @param string         $uuid The object.
	 * @param ObjectNoteStep $step The step.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When it may not.
	 */
	private function requireUpdateOnce(string $uuid, ObjectNoteStep $step): void {
		if ($step->checked(uuid: $uuid) === true) {
			return;
		}

		$refusal = $this->l10n->t('This flow run may not change object %s, so it cannot add a note to it.', [$uuid]);
		$this->rights->requireUpdate(uuid: $uuid, actor: $step->actor, refusal: $refusal);
	}//end requireUpdateOnce()

	/**
	 * Who the note is filed under: the configured author, for a run as an administrator or as a holder of `noteAs`, else the run identity.
	 *
	 * An author that is no enabled account is refused, or, with `unknownAuthor: external`, becomes
	 * an external actor named by the author id.
	 *
	 * @param array          $json The item's JSON.
	 * @param string         $uuid The object the note is filed on.
	 * @param ObjectNoteStep $step The step.
	 *
	 * @return NoteAuthor The author.
	 *
	 * @throws RuntimeException When the author is set by a run that is no administrator and holds no `noteAs`, or is no enabled account.
	 *
	 * @spec openspec/changes/note-as-another-author-right/specs/flow-object-notes-and-follows/spec.md
	 */
	private function authorOf(array $json, string $uuid, ObjectNoteStep $step): NoteAuthor {
		$author = ObjectStepTarget::rendered(template: ($step->call->config['author'] ?? null), json: $json);
		if ($author === '' || $author === $step->actor->getUID()) {
			return new NoteAuthor(type: 'users', id: $step->actor->getUID());
		}

		if ($this->people->isAdmin(user: $step->actor) === false
			&& $this->rights->mayNoteAs(uuid: $uuid, actor: $step->actor) === false
		) {
			throw new RuntimeException(
				$this->l10n->t(
					'Only a flow that runs as an administrator, or as an account holding noteAs on the object, '
					. 'may file a note under another account ("%s").',
					[$author]
				)
			);
		}

		return $this->accountOrExternal(author: $author, config: $step->call->config);
	}//end authorOf()

	/**
	 * An enabled account as a user author, else an external author when the step allows it.
	 *
	 * @param string $author The rendered author id.
	 * @param array  $config The step configuration.
	 *
	 * @return NoteAuthor The author.
	 *
	 * @throws RuntimeException When it is no enabled account and the step refuses unknown authors.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
	 */
	private function accountOrExternal(string $author, array $config): NoteAuthor {
		if ($this->people->enabled(uid: $author) !== null) {
			return new NoteAuthor(type: 'users', id: $author);
		}

		if (($config['unknownAuthor'] ?? 'refuse') === 'external') {
			return new NoteAuthor(type: NoteAuthor::EXTERNAL, id: $author);
		}

		throw new RuntimeException($this->l10n->t('The note author "%s" is not an enabled user account.', [$author]));
	}//end accountOrExternal()

	/**
	 * What kind of step this is. Calls the register to write.
	 *
	 * @return string The BPMN kind.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
	 */
	#[\Override]
	public function getKind(): string {
		return IFlowNodeTaxonomy::KIND_SERVICE_TASK;
	}//end getKind()

	/**
	 * Where an author should look for this step.
	 *
	 * @return string The palette category.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
	 */
	#[\Override]
	public function getCategory(): string {
		return IFlowNodeTaxonomy::CATEGORY_OBJECTS;
	}//end getCategory()
}//end class
