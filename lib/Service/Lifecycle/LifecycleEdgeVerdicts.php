<?php

/**
 * OpenRegister lifecycle edge verdicts.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Lifecycle;

use OCA\OpenRegister\Lifecycle\GuardResult;
use OCA\OpenRegister\Lifecycle\LifecycleGuardInterface;
use OCA\OpenRegister\Lifecycle\LifecycleInputsInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Marks the edges-mode moves whose guard refuses the reader as blocked, with the guard's message.
 *
 * In provider mode the app published each move with `blocked` and the reason
 * itself. In edges mode OpenRegister lists the edges, so it asks each edge's
 * `requires` guard the question the save path will ask, and a list reader
 * sees a refused move disabled with its reason before the click. A guard that
 * cannot be resolved or throws leaves the move as listed: the save path still
 * refuses it, and the list never hides a move on a broken guard.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
class LifecycleEdgeVerdicts {
	/**
	 * Constructor.
	 *
	 * @param LifecycleGuardRegistryInterface $guards Resolves a `requires` tag to its guard.
	 * @param LoggerInterface                 $logger Logs a guard that could not be asked.
	 */
	public function __construct(
		private readonly LifecycleGuardRegistryInterface $guards,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The listed moves, each one its guard refuses marked `blocked` with the guard's message as `description`.
	 *
	 * @param list<array<string, mixed>> $available The moves as listed.
	 * @param LifecycleEdgeQuestion      $question  The object, the reader and the input fields each edge
	 *                                              declares; a guard that answers inputs may offer only these.
	 *
	 * @return list<array<string, mixed>> The moves, refused ones blocked.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function mark(array $available, LifecycleEdgeQuestion $question): array {
		$marked = [];
		foreach ($available as $item) {
			$marked[] = $this->markOne(item: $item, move: $question->forAction(action: (string)($item['action'] ?? '')));
		}

		return $marked;
	}//end mark()

	/**
	 * One move, blocked when its guard refuses the reader.
	 *
	 * @param array<string, mixed>  $item The move as listed.
	 * @param LifecycleEdgeQuestion $move The question about this move.
	 *
	 * @return array<string, mixed>
	 */
	private function markOne(array $item, LifecycleEdgeQuestion $move): array {
		$requires = trim((string)($item['requires'] ?? ''));
		if ($requires === '') {
			return $item;
		}

		try {
			$guard  = $this->guards->resolve($requires);
			$item   = self::withInputs(item: $item, inputs: $this->answeredInputs(guard: $guard, move: $move));
			$result = $guard->check(object: $move->object, action: $move->action(), userId: $move->userId);
		} catch (Throwable $e) {
			$this->warnUnasked(context: ['requires' => $requires, 'action' => $item['action'] ?? null, 'exception' => $e->getMessage()]);
			return $item;
		}

		return $this->withVerdict(item: $item, result: $result);
	}//end markOne()

	/**
	 * The move with the inputs its guard answered; as listed when it answered none.
	 *
	 * @param array<string, mixed>            $item   The move as listed.
	 * @param list<array<string, mixed>>|null $inputs The answered inputs in the published shape, or null.
	 *
	 * @return array<string, mixed>
	 */
	private static function withInputs(array $item, ?array $inputs): array {
		if ($inputs !== null) {
			$item['inputs'] = $inputs;
		}

		return $item;
	}//end withInputs()

	/**
	 * Log that a listed move's guard could not be asked.
	 *
	 * @param array<string, mixed> $context The guard, the action and the exception message.
	 *
	 * @return void
	 */
	private function warnUnasked(array $context): void {
		$this->logger->warning(
			message: '[LifecycleEdgeVerdicts] Guard could not be asked for a listed move; the move stays as listed.',
			context: $context
		);
	}//end warnUnasked()

	/**
	 * The move as listed when the guard allows it, else blocked with the guard's message as its description.
	 *
	 * @param array<string, mixed> $item   The move as listed.
	 * @param GuardResult          $result The guard's answer.
	 *
	 * @return array<string, mixed>
	 */
	private function withVerdict(array $item, GuardResult $result): array {
		if ($result->isAllowed() === true) {
			return $item;
		}

		$item['blocked'] = true;
		$message         = trim((string)$result->getMessage());
		if ($message !== '') {
			$item['description'] = $message;
		}

		return $item;
	}//end withVerdict()

	/**
	 * The inputs the move's guard answers for this object in the published shape, or null when it answers none.
	 *
	 * @param LifecycleGuardInterface $guard The edge's guard.
	 * @param LifecycleEdgeQuestion   $move  The question about this move.
	 *
	 * @return list<array<string, mixed>>|null
	 */
	private function answeredInputs(LifecycleGuardInterface $guard, LifecycleEdgeQuestion $move): ?array {
		if ($guard instanceof LifecycleInputsInterface === false) {
			return null;
		}

		$answered = $guard->inputsFor(object: $move->object, action: $move->action(), userId: $move->userId);
		if ($answered === null) {
			return null;
		}

		return $this->publishedInputs(answered: $answered, declared: $move->declaredInputs());
	}//end answeredInputs()

	/**
	 * The answered inputs in the published shape, leaving out each one the edge does not declare.
	 *
	 * @param array<int, mixed> $answered The inputs the guard answered.
	 * @param list<string>      $declared The input fields the edge declares.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function publishedInputs(array $answered, array $declared): array {
		$inputs = [];
		foreach ($answered as $input) {
			$published = $this->publishedInput(input: $input, declared: $declared);
			if ($published !== null) {
				$inputs[] = $published;
			}
		}

		return $inputs;
	}//end publishedInputs()

	/**
	 * One answered input in the published shape, or null when the edge does not declare its field.
	 *
	 * @param mixed        $input    The answered input.
	 * @param list<string> $declared The input fields the edge declares.
	 *
	 * @return array<string, mixed>|null
	 */
	private function publishedInput(mixed $input, array $declared): ?array {
		if (is_array($input) === false) {
			$input = [];
		}

		$field = trim((string)($input['field'] ?? ''));
		if ($field === '' || in_array($field, $declared, true) === false) {
			$this->logger->warning(
				message: '[LifecycleEdgeVerdicts] A guard answered an input the edge does not declare; it is not offered.',
				context: ['field' => $field]
			);
			return null;
		}

		return $this->publishedShape(field: $field, input: $input);
	}//end publishedInput()

	/**
	 * A declared input in the published shape: its field, whether it is required, its label and its options.
	 *
	 * @param string               $field The declared field.
	 * @param array<string, mixed> $input The answered input.
	 *
	 * @return array<string, mixed>
	 */
	private function publishedShape(string $field, array $input): array {
		$published = ['field' => $field, 'required' => (($input['required'] ?? false) === true)];

		return $this->withLabelAndOptions(published: $published, input: $input);
	}//end publishedShape()

	/**
	 * A published input with the answered label and options added, when they are given.
	 *
	 * @param array<string, mixed> $published The published field and required flag.
	 * @param array<string, mixed> $input     The answered input.
	 *
	 * @return array<string, mixed>
	 */
	private function withLabelAndOptions(array $published, array $input): array {
		$label = trim((string)($input['label'] ?? ''));
		if ($label !== '') {
			$published['label'] = $label;
		}

		$options = $this->publishedOptions(options: (array)($input['options'] ?? []));
		if ($options !== []) {
			$published['options'] = $options;
		}

		return $published;
	}//end withLabelAndOptions()

	/**
	 * The usable options of an answered input, each labelled by its value when it has no label.
	 *
	 * @param array<int, mixed> $options The answered options.
	 *
	 * @return list<array{value: string, label: string}>
	 */
	private function publishedOptions(array $options): array {
		$published = [];
		foreach ($options as $option) {
			$usable = self::publishedOption(option: $option);
			if ($usable !== null) {
				$published[] = $usable;
			}
		}

		return $published;
	}//end publishedOptions()

	/**
	 * One answered option labelled by its value when it has no label, or null when it has no value.
	 *
	 * @param mixed $option The answered option.
	 *
	 * @return array{value: string, label: string}|null
	 */
	private static function publishedOption(mixed $option): ?array {
		if (is_array($option) === false) {
			return null;
		}

		$value = trim((string)($option['value'] ?? ''));
		if ($value === '') {
			return null;
		}

		$label = trim((string)($option['label'] ?? ''));
		if ($label === '') {
			$label = $value;
		}

		return ['value' => $value, 'label' => $label];
	}//end publishedOption()
}//end class
