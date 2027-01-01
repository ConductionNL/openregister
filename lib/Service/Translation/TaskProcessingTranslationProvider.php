<?php

/**
 * OpenRegister TaskProcessingTranslationProvider
 *
 * Translates through Nextcloud's Task Processing, the AI the administrator
 * already chose: plain machine translation, or a fenced prompt carrying the
 * glossary and style guide, checked afterwards (design D-1, D-2, D-5).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Translation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/ai-translation-with-a-glossary/specs
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Translation;

use OCP\IUserSession;
use OCP\TaskProcessing\IManager;
use OCP\TaskProcessing\Task;
use OCP\TaskProcessing\TaskTypes\TextToText;
use OCP\TaskProcessing\TaskTypes\TextToTextTranslate;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * A translation provider over Task Processing, with a checked glossary.
 *
 * @spec openspec/changes/ai-translation-with-a-glossary/specs
 */
class TaskProcessingTranslationProvider implements DetailedTranslationProviderInterface {

	/**
	 * The provider identifier.
	 *
	 * @var string
	 */
	public const IDENTIFIER = 'taskprocessing';

	/**
	 * Constructor.
	 *
	 * @param IManager        $taskProcessing Nextcloud's Task Processing.
	 * @param GlossaryService $glossary       The glossary and style guides.
	 * @param IUserSession    $userSession    The acting user the task runs as.
	 * @param LoggerInterface $logger         The logger.
	 */
	public function __construct(
		private readonly IManager $taskProcessing,
		private readonly GlossaryService $glossary,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Translate a text; null when no task type is available or the task fails.
	 *
	 * @param string       $text The source text.
	 * @param LanguagePair $pair The language pair.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/ai-translation-with-a-glossary/specs
	 */
	#[\Override]
	public function translate(string $text, LanguagePair $pair): ?string {
		return $this->translateDetailed(text: $text, pair: $pair)?->text;
	}//end translate()

	/**
	 * The provider identifier.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/ai-translation-with-a-glossary/specs
	 */
	#[\Override]
	public function getIdentifier(): string {
		return self::IDENTIFIER;
	}//end getIdentifier()

	/**
	 * The names of the Task Processing providers Nextcloud prefers for the two
	 * task types this provider runs, as `task type => provider name`; a type
	 * without a provider is left out.
	 *
	 * @return array<string, string>
	 *
	 * @spec openspec/changes/ai-translation-with-a-glossary/specs
	 */
	public function providerNames(): array {
		$names = [];
		foreach ([TextToTextTranslate::ID, TextToText::ID] as $taskTypeId) {
			try {
				$names[$taskTypeId] = (string) $this->taskProcessing->getPreferredProvider($taskTypeId)->getName();
			} catch (Throwable $failure) {
				continue;
			}
		}

		return $names;
	}//end providerNames()

	/**
	 * Translate a text and report the matched glossary terms the translation
	 * left out.
	 *
	 * Without matched terms and without a style guide the dedicated translate
	 * task runs; otherwise a text-to-text prompt carries them, falling back to
	 * the translate task when that type is not available.
	 *
	 * @param string       $text     The source text.
	 * @param LanguagePair $pair     The language pair.
	 * @param string|null  $register The register the text belongs to, if any.
	 *
	 * @return TranslationOutcome|null Null when no task type is available or the task gives no text.
	 *
	 * @spec openspec/changes/ai-translation-with-a-glossary/specs
	 */
	#[\Override]
	public function translateDetailed(string $text, LanguagePair $pair, ?string $register=null): ?TranslationOutcome {
		$guidance = new TranslationGuidance(
			entries: $this->glossary->entriesFor(text: $text, pair: $pair, register: $register),
			style: $this->glossary->styleGuideFor(language: $pair->toLong)
		);
		$task     = $this->taskFor(candidates: self::candidateInputs(translate: self::translateInput(text: $text, pair: $pair), guidance: $guidance));
		if ($task === null) {
			return null;
		}

		$output = $this->run(task: $task);
		if ($output === null) {
			return null;
		}

		return new TranslationOutcome(text: $output, missingTerms: self::missingTerms(entries: $guidance->entries, output: $output));
	}//end translateDetailed()

	/**
	 * The task inputs to try, per task type, in order of preference: the fenced
	 * text-to-text prompt when there are matched terms or a style guide, then
	 * the dedicated translate task.
	 *
	 * @param array{input: string, origin_language: string, target_language: string} $translate The input of the dedicated translate task.
	 * @param TranslationGuidance                                                     $guidance  The matched entries and the style guide.
	 *
	 * @return array<string, array<string, string>> Task type id => task input.
	 */
	private static function candidateInputs(array $translate, TranslationGuidance $guidance): array {
		$candidates = [];
		if ($guidance->isEmpty() === false) {
			$candidates[TextToText::ID] = ['input' => self::fencedPrompt(translate: $translate, guidance: $guidance)];
		}

		$candidates[TextToTextTranslate::ID] = $translate;

		return $candidates;
	}//end candidateInputs()

	/**
	 * The input of the dedicated translate task: the text and both languages.
	 *
	 * @param string       $text The source text.
	 * @param LanguagePair $pair The language pair.
	 *
	 * @return array{input: string, origin_language: string, target_language: string} The task input.
	 */
	private static function translateInput(string $text, LanguagePair $pair): array {
		return ['input' => $text, 'origin_language' => $pair->fromLong, 'target_language' => $pair->toLong];
	}//end translateInput()

	/**
	 * The task for the first candidate whose task type is available to the
	 * current user, or null when none is.
	 *
	 * @param array<string, array<string, string>> $candidates Task type id => task input, in order of preference.
	 *
	 * @return Task|null
	 */
	private function taskFor(array $candidates): ?Task {
		$userId    = $this->userSession->getUser()?->getUID();
		$available = $this->taskProcessing->getAvailableTaskTypeIds(userId: $userId);
		foreach ($candidates as $taskTypeId => $input) {
			if (in_array($taskTypeId, $available, true) === true) {
				return new Task(taskTypeId: $taskTypeId, input: $input, appId: 'openregister', userId: $userId);
			}
		}

		return null;
	}//end taskFor()

	/**
	 * The fenced prompt: the instructions first, built from administered data
	 * only, and the record's text last between tags, so it is read as data.
	 *
	 * @param string              $text     The source text.
	 * @param LanguagePair        $pair     The language pair.
	 * @param TranslationGuidance $guidance The matched entries (GlossaryService::entriesFor()) and the style guide.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/ai-translation-with-a-glossary/specs
	 */
	public static function prompt(string $text, LanguagePair $pair, TranslationGuidance $guidance): string {
		return self::fencedPrompt(translate: self::translateInput(text: $text, pair: $pair), guidance: $guidance);
	}//end prompt()

	/**
	 * The fenced prompt for a translate task input and its guidance.
	 *
	 * @param array{input: string, origin_language: string, target_language: string} $translate The text and both languages.
	 * @param TranslationGuidance                                                     $guidance  The matched entries and the style guide.
	 *
	 * @return string
	 */
	private static function fencedPrompt(array $translate, TranslationGuidance $guidance): string {
		$lines = [sprintf('Translate the text between <text> tags from %s to %s.', $translate['origin_language'], $translate['target_language'])];

		$lines = array_merge($lines, self::termInstructions(entries: $guidance->entries));

		$style = $guidance->style;
		if ($style !== null) {
			$lines[] = trim(sprintf('Style: %s. %s', $style['formality'], $style['instructions']));
		}

		$lines[] = 'Return only the translation, without the tags and without comments.';
		$lines[] = '<text>'.$translate['input'].'</text>';

		return implode("\n", $lines);
	}//end fencedPrompt()

	/**
	 * The prompt lines that name the terms to translate exactly and the terms to keep.
	 *
	 * @param list<array<string, mixed>> $entries The matched entries.
	 *
	 * @return list<string>
	 */
	private static function termInstructions(array $entries): array {
		$kept = array_filter($entries, static fn (array $entry): bool => $entry['doNotTranslate'] === true);
		$used = array_filter($entries, static fn (array $entry): bool => $entry['doNotTranslate'] !== true);

		return [
			...self::termLine(
				lead: 'Use exactly these translations for these terms: ',
				terms: array_map(static fn (array $entry): string => sprintf('"%s" -> "%s"', $entry['term'], $entry['translation']), $used)
			),
			...self::termLine(
				lead: 'Leave these terms untranslated: ',
				terms: array_map(static fn (array $entry): string => sprintf('"%s"', $entry['term']), $kept)
			),
		];
	}//end termInstructions()

	/**
	 * One prompt line that lists terms after a lead, or no line when there are none.
	 *
	 * @param string       $lead  The sentence the list follows.
	 * @param array<string> $terms The terms, already quoted.
	 *
	 * @return list<string> The line, or an empty list.
	 */
	private static function termLine(string $lead, array $terms): array {
		if ($terms === []) {
			return [];
		}

		return [$lead.implode(', ', $terms).'.'];
	}//end termLine()

	/**
	 * The matched terms whose required text is not in the translation: the
	 * translation, or the term itself when it is kept as is.
	 *
	 * @param list<array<string, mixed>> $entries The matched entries (GlossaryService::entriesFor()).
	 * @param string                     $output  The translation.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
	 */
	private static function missingTerms(array $entries, string $output): array {
		$missing = [];
		foreach ($entries as $entry) {
			$expected = $entry['translation'];
			if ($entry['doNotTranslate'] === true) {
				$expected = $entry['term'];
			}

			if (GlossaryMatch::contains(needle: $expected, haystack: $output) === false) {
				$missing[] = $entry['term'];
			}
		}

		return $missing;
	}//end missingTerms()

	/**
	 * Run a task and answer its text output, or null on failure or no text.
	 *
	 * @param Task $task The task.
	 *
	 * @return string|null
	 */
	private function run(Task $task): ?string {
		try {
			$done = $this->taskProcessing->runTask($task);
		} catch (Throwable $failure) {
			$this->logger->warning(
				'[TaskProcessingTranslationProvider] The translation task failed',
				['taskType' => $task->getTaskTypeId(), 'exception' => $failure->getMessage()]
			);
			return null;
		}

		return $this->textOf(task: $done);
	}//end run()

	/**
	 * The trimmed text output of a finished task, or null when it has none.
	 *
	 * @param Task $task The finished task.
	 *
	 * @return string|null
	 */
	private function textOf(Task $task): ?string {
		$output = trim((string) ($task->getOutput()['output'] ?? ''));
		if ($output === '') {
			return null;
		}

		return $output;
	}//end textOf()
}//end class
