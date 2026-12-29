<?php

/**
 * The editor form of the object-note flow step.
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

use OCP\IL10N;

/**
 * The fields ObjectNoteNode shows in the flow editor: the target, the dedupe and the sync fields.
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
 */
final class ObjectNoteConfigForm {

	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n Translations for the labels and help texts.
	 */
	public function __construct(
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * The editor form.
	 *
	 * @return array<int, array<string, mixed>> The fields.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
	 */
	public function fields(): array {
		return [...$this->targetFields(), ...$this->dedupeFields(), ...$this->syncFields()];
	}//end fields()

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
}//end class
