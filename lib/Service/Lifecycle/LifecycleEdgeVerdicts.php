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
	 * @param array<string, mixed>       $object    The object payload at its current state.
	 * @param string                     $userId    The reader, '' when no user is signed in.
	 * @param array<string, list<string>> $declared The input fields each edge declares, by edge id; a guard
	 *                                              that answers inputs may offer only these.
	 *
	 * @return list<array<string, mixed>> The moves, refused ones blocked.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function mark(array $available, array $object, string $userId, array $declared=[]): array {
		$marked = [];
		foreach ($available as $item) {
			$marked[] = $this->markOne(item: $item, object: $object, userId: $userId, declared: $declared[(string)($item['action'] ?? '')] ?? []);
		}

		return $marked;
	}//end mark()

	/**
	 * One move, blocked when its guard refuses the reader.
	 *
	 * @param array<string, mixed> $item   The move as listed.
	 * @param array<string, mixed> $object The object payload.
	 * @param string               $userId The reader.
	 * @param list<string>         $declared The input fields the edge declares.
	 *
	 * @return array<string, mixed>
	 */
	private function markOne(array $item, array $object, string $userId, array $declared): array {
		$requires = trim((string)($item['requires'] ?? ''));
		if ($requires === '') {
			return $item;
		}

		try {
			$guard  = $this->guards->resolve($requires);
			$item   = $this->withAnsweredInputs(guard: $guard, item: $item, object: $object, userId: $userId, declared: $declared);
			$result = $guard->check(
				object: $object,
				action: (string)($item['action'] ?? ''),
				userId: $userId
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[LifecycleEdgeVerdicts] Guard could not be asked for a listed move; the move stays as listed.',
				context: ['requires' => $requires, 'action' => $item['action'] ?? null, 'exception' => $e->getMessage()]
			);
			return $item;
		}

		if ($result->isAllowed() === true) {
			return $item;
		}

		$item['blocked'] = true;
		$message         = trim((string)$result->getMessage());
		if ($message !== '') {
			$item['description'] = $message;
		}

		return $item;
	}//end markOne()

	/**
	 * The move with the inputs its guard answers for this object, when the guard answers any.
	 *
	 * @param LifecycleGuardInterface $guard    The edge's guard.
	 * @param array<string, mixed>    $item     The move as listed.
	 * @param array<string, mixed>    $object   The object payload.
	 * @param string                  $userId   The reader.
	 * @param list<string>            $declared The input fields the edge declares.
	 *
	 * @return array<string, mixed>
	 */
	private function withAnsweredInputs(LifecycleGuardInterface $guard, array $item, array $object, string $userId, array $declared): array {
		if ($guard instanceof LifecycleInputsInterface === false) {
			return $item;
		}

		$answered = $guard->inputsFor(object: $object, action: (string)($item['action'] ?? ''), userId: $userId);
		if ($answered === null) {
			return $item;
		}

		$inputs = [];
		foreach ($answered as $input) {
			$published = $this->publishedInput(input: $input, declared: $declared);
			if ($published !== null) {
				$inputs[] = $published;
			}
		}

		$item['inputs'] = $inputs;
		return $item;
	}//end withAnsweredInputs()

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

		$published = ['field' => $field, 'required' => (($input['required'] ?? false) === true)];
		$label     = trim((string)($input['label'] ?? ''));
		if ($label !== '') {
			$published['label'] = $label;
		}

		$options = $this->publishedOptions(options: (array)($input['options'] ?? []));
		if ($options !== []) {
			$published['options'] = $options;
		}

		return $published;
	}//end publishedInput()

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
			if (is_array($option) === false) {
				continue;
			}

			$value = trim((string)($option['value'] ?? ''));
			if ($value === '') {
				continue;
			}

			$label = trim((string)($option['label'] ?? ''));
			if ($label === '') {
				$label = $value;
			}

			$published[] = ['value' => $value, 'label' => $label];
		}

		return $published;
	}//end publishedOptions()
}//end class
