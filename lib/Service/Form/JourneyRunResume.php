<?php

/**
 * JourneyRunResume: read a saved journey run back as its answers and the step it reached.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Form
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Form;

use OCA\OpenRegister\Exception\FormSubmitRefusedException;
use OCP\IL10N;

/**
 * The read side of resuming a journey run, for JourneyRunService::resume().
 *
 * JourneyRunService decides whose run it is and which journey and
 * destination it belongs to; this class finds that owner's draft, reads the
 * answers back through the destination's mapping and follows the `next`
 * rules to the first step whose fields are not all answered. Every miss
 * answers the same 404, so a resume is not an oracle for which runs exist.
 *
 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-run-must-be-resumable-without-becoming-an-oracle
 */
class JourneyRunResume {

	/**
	 * Wire the resume.
	 *
	 * @param FormSubmitServiceInterface $submits    Finds and reads drafts.
	 * @param LocalConditionEvaluator    $conditions Evaluates `next` rules.
	 * @param IL10N                      $l10n       Translates refusals.
	 */
	public function __construct(
		private readonly FormSubmitServiceInterface $submits,
		private readonly LocalConditionEvaluator $conditions,
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * The run the owner resumes: its draft, its answers and the step it reached.
	 *
	 * The run is saved under the journey's first write; a journey without a
	 * write has no runs, so resuming one answers the same 404 as any miss.
	 *
	 * @param JourneyDefinition $journey The journey.
	 * @param FormSubmitter     $runner  The subject or token owner, scoped to the run.
	 *
	 * @return array{journey: string, run: string, step: string, fields: list<string>, answers: array<string, mixed>, updatedAt: string} The run.
	 *
	 * @throws FormSubmitRefusedException 404 no such run.
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-run-must-be-resumable-without-becoming-an-oracle
	 */
	public function run(JourneyDefinition $journey, FormSubmitter $runner): array {
		$destination = $journey->firstWrite();
		if ($destination === null) {
			throw $this->noSuchRun();
		}

		$draft   = $this->ownDraft(destination: $destination, submitter: $runner);
		$reached = $this->reachedWith(journey: $journey, answers: self::answersFrom(write: $destination, data: $draft['data']));

		return ['journey' => $journey->id, 'run' => $draft['id']] + $reached + ['updatedAt' => $draft['updatedAt']];
	}//end run()

	/**
	 * Where a run with these answers resumes: the step it reached, that step's fields, and the answers.
	 *
	 * @param JourneyDefinition    $journey The journey.
	 * @param array<string, mixed> $answers The answers read back from the run's draft.
	 *
	 * @return array{step: string, fields: list<string>, answers: array<string, mixed>} The step, its fields and the answers.
	 */
	private function reachedWith(JourneyDefinition $journey, array $answers): array {
		$step = $this->reachedStep(journey: $journey, answers: $answers);

		return ['step' => $step, 'fields' => $journey->fieldsOf(stepId: $step), 'answers' => $answers];
	}//end reachedWith()

	/**
	 * The answers a draft records: its properties mapped back to the fields that wrote them.
	 *
	 * Without a mapping the draft's properties are the answers; with one, each
	 * `{ field, property }` pair whose property the draft holds gives that
	 * field its value. Fixed values are the journey's, not answers.
	 *
	 * @param array<string, mixed> $write The destination write.
	 * @param array<string, mixed> $data  The draft's data.
	 *
	 * @return array<string, mixed> The answers, keyed by field name.
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-run-must-be-resumable-without-becoming-an-oracle
	 */
	public static function answersFrom(array $write, array $data): array {
		$mapping = $write['mapping'] ?? null;
		if (is_array($mapping) === false) {
			return array_filter($data, static fn (string|int $name): bool => self::isAnswerKey(name: $name), ARRAY_FILTER_USE_KEY);
		}

		$answers = [];
		foreach ((array)($mapping['fields'] ?? []) as $field) {
			$pair = self::mappedPair(field: $field);
			if ($pair !== null && array_key_exists($pair[1], $data) === true) {
				$answers[$pair[0]] = $data[$pair[1]];
			}
		}

		return $answers;
	}//end answersFrom()

	/**
	 * Whether an unmapped draft property is an answer: not the id, the uuid or a `_`/`@` meta key.
	 *
	 * @param string|int $name The property name.
	 *
	 * @return bool
	 */
	private static function isAnswerKey(string|int $name): bool {
		$name = (string)$name;

		return in_array($name, ['id', 'uuid'], true) === false
			&& str_starts_with($name, '_') === false
			&& str_starts_with($name, '@') === false;
	}//end isAnswerKey()

	/**
	 * The field and property of one mapping entry, or null when it names neither fully.
	 *
	 * @param mixed $field The mapping entry, `{ field, property }`.
	 *
	 * @return array{0: string, 1: string}|null The field name and the property.
	 */
	private static function mappedPair(mixed $field): ?array {
		if (is_array($field) === false) {
			return null;
		}

		$name     = (string)($field['field'] ?? '');
		$property = (string)($field['property'] ?? '');
		if ($name === '' || $property === '') {
			return null;
		}

		return [$name, $property];
	}//end mappedPair()

	/**
	 * The step a run reached: the first, following the `next` rules, with a field not yet answered.
	 *
	 * A run whose every step on its path is answered resumes at its last step.
	 *
	 * @param JourneyDefinition    $journey The journey.
	 * @param array<string, mixed> $answers The recorded answers.
	 *
	 * @return string The step id.
	 */
	private function reachedStep(JourneyDefinition $journey, array $answers): string {
		// A draft row carries every declared property, so a field the run never
		// answered reads back as null: that is still a field to ask, not an answer.
		$given   = array_keys(array_filter($answers, static fn (mixed $value): bool => $value !== null));
		$current = $journey->stepIds()[0];
		$visited = [];
		$holds   = fn (array $when): bool => $this->conditions->holds(condition: $when, values: $answers);
		while (isset($visited[$current]) === false && array_diff($journey->fieldsOf(stepId: $current), $given) === []) {
			$visited[$current] = true;
			$next = $journey->nextAfter(stepId: $current, holds: $holds);
			if ($next === null) {
				return $current;
			}

			$current = $next;
		}

		return $current;
	}//end reachedStep()

	/**
	 * The owner's draft: the one named, else the newest; any miss is the one 404.
	 *
	 * @param array<string, mixed> $destination The destination write.
	 * @param FormSubmitter        $submitter   The subject or token owner, and the run id.
	 *
	 * @return array{id: string, status: string, data: array<string, mixed>, updatedAt: string} The draft.
	 *
	 * @throws FormSubmitRefusedException 404 no such run.
	 */
	private function ownDraft(array $destination, FormSubmitter $submitter): array {
		if ($submitter->draftId === null) {
			$draft = $this->submits->findDraft(destination: $destination, submitter: $submitter);
			if ($draft === null) {
				throw $this->noSuchRun();
			}

			return $draft;
		}

		return $this->namedDraft(destination: $destination, submitter: $submitter);
	}//end ownDraft()

	/**
	 * The owner's draft the run id names; a 404 is the one "no such run".
	 *
	 * @param array<string, mixed> $destination The destination write.
	 * @param FormSubmitter        $submitter   The subject or token owner, and the run id.
	 *
	 * @return array{id: string, status: string, data: array<string, mixed>, updatedAt: string} The draft.
	 *
	 * @throws FormSubmitRefusedException 404 no such run; any other refusal of readDraft().
	 */
	private function namedDraft(array $destination, FormSubmitter $submitter): array {
		return $this->missIsNoSuchRun(call: fn (): array => $this->submits->readDraft(destination: $destination, submitter: $submitter));
	}//end namedDraft()

	/**
	 * Run a lookup of a run, its draft or its journey, with its 404 answered as the one "no such run".
	 *
	 * Every other refusal passes through as it is.
	 *
	 * @param callable():T $call The lookup.
	 *
	 * @return T What the lookup returns.
	 *
	 * @throws FormSubmitRefusedException 404 no such run; any other refusal of the lookup.
	 *
	 * @template T
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-run-must-be-resumable-without-becoming-an-oracle
	 */
	public function missIsNoSuchRun(callable $call): mixed {
		try {
			return $call();
		} catch (FormSubmitRefusedException $refused) {
			if ($refused->getStatus() === 404) {
				throw $this->noSuchRun();
			}

			throw $refused;
		}
	}//end missIsNoSuchRun()

	/**
	 * The one 404 every miss answers.
	 *
	 * @return FormSubmitRefusedException The refusal.
	 */
	private function noSuchRun(): FormSubmitRefusedException {
		return new FormSubmitRefusedException(message: $this->l10n->t('This run does not exist.'), status: 404);
	}//end noSuchRun()
}//end class
