<?php

/**
 * Repeats the answer of an integration create that is sent again under the same Idempotency-Key.
 *
 * A phone that books time while offline queues the create and sends it again
 * when the connection comes back; when the first send did reach the server but
 * its answer got lost, the replay would make a second linked thing. With an
 * Idempotency-Key the replay gets the first answer and nothing is created.
 *
 * The answers live in the same store as the form submit answers (24 hours, one
 * small file per key, a hash of the scope and the key as its name). A stored
 * answer is bound to the signed-in user and the payload, so a key alone never
 * hands somebody else's answer over: another user or another payload under the
 * same key gets a 409, as does a replay while the first create still runs.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Integration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/integration-registry/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Integration;

use OCA\OpenRegister\Kernel\Contracts\IdempotentAnswerStoreInterface;
use OCP\IUserSession;

/**
 * Run an integration create at most once per Idempotency-Key.
 *
 * @spec openspec/specs/integration-registry/spec.md
 */
class IntegrationCreateIdempotency {
	/**
	 * Constructor.
	 *
	 * Without a store every create runs, key or not (a controller built outside the container).
	 *
	 * @param IdempotentAnswerStoreInterface|null $store       Reserves keys and remembers answers for 24 hours.
	 * @param IUserSession|null                   $userSession Who sends the create; a stored answer is bound to them.
	 *
	 * @spec openspec/specs/integration-registry/spec.md
	 */
	public function __construct(
		private readonly ?IdempotentAnswerStoreInterface $store = null,
		private readonly ?IUserSession $userSession = null,
	) {
	}//end __construct()

	/**
	 * Run the create once per key: a remembered answer is repeated, a fresh one remembered.
	 *
	 * An empty key, or a runner without a store, runs the create without any idempotency handling.
	 *
	 * @param IntegrationCreateRequest $request The key, integration, object and payload of the create.
	 * @param callable(): array<mixed> $create  Runs the create and returns its answer.
	 *
	 * @return array{answer: array<mixed>, replayed: bool} The answer, and whether it was a remembered one.
	 *
	 * @throws IdempotencyConflictException When the key is in use by a running create, another user or another payload.
	 *
	 * @spec openspec/specs/integration-registry/spec.md
	 */
	public function run(IntegrationCreateRequest $request, callable $create): array {
		$key = trim($request->key);
		if ($key === '' || $this->store === null) {
			return ['answer' => $create(), 'replayed' => false];
		}

		$slot = [
			'scope'   => $request->scope(),
			'key'     => $key,
			'binding' => $this->store->bindingFor(subject: $this->subject(), payload: $request->payload),
		];
		if ($this->store->tryReserve(scope: $slot['scope'], key: $key) === false) {
			throw new IdempotencyConflictException(message: 'A create with this Idempotency-Key is still running.');
		}

		return self::reserved(store: $this->store, slot: $slot, create: $create);
	}//end run()

	/**
	 * Answer a create whose key is reserved, and release the key whatever happens.
	 *
	 * @param IdempotentAnswerStoreInterface                      $store  Remembers answers and releases keys.
	 * @param array{scope: string, key: string, binding: string} $slot   The reserved key, its scope and the caller's binding.
	 * @param callable(): array<mixed>                             $create Runs the create and returns its answer.
	 *
	 * @return array{answer: array<mixed>, replayed: bool} The answer, and whether it was a remembered one.
	 *
	 * @throws IdempotencyConflictException When the key is in use by another user or another payload.
	 */
	private static function reserved(IdempotentAnswerStoreInterface $store, array $slot, callable $create): array {
		try {
			$remembered = $store->remembered(scope: $slot['scope'], key: $slot['key'], binding: $slot['binding']);
			return self::answerOnce(remembered: $remembered, create: self::remembering(store: $store, slot: $slot, create: $create));
		} finally {
			$store->release(scope: $slot['scope'], key: $slot['key']);
		}
	}//end reserved()

	/**
	 * The create, wrapped so its answer is remembered under the reserved key.
	 *
	 * @param IdempotentAnswerStoreInterface                      $store  Remembers the answer.
	 * @param array{scope: string, key: string, binding: string} $slot   The reserved key, its scope and the caller's binding.
	 * @param callable(): array<mixed>                             $create Runs the create and returns its answer.
	 *
	 * @return callable(): array<mixed> The remembering create.
	 */
	private static function remembering(IdempotentAnswerStoreInterface $store, array $slot, callable $create): callable {
		return static function () use ($store, $slot, $create): array {
			$answer = $create();
			$store->remember(scope: $slot['scope'], key: $slot['key'], binding: $slot['binding'], answer: $answer);
			return $answer;
		};
	}//end remembering()

	/**
	 * The remembered answer of a reserved key, or the answer of a fresh create, remembered.
	 *
	 * @param array{state: string, answer: array<mixed>|null} $remembered What the store remembers of the key.
	 * @param callable(): array<mixed>                         $create     Runs the create, remembers and returns its answer.
	 *
	 * @return array{answer: array<mixed>, replayed: bool} The answer, and whether it was a remembered one.
	 *
	 * @throws IdempotencyConflictException When the key was used by another user or for another payload.
	 */
	private static function answerOnce(array $remembered, callable $create): array {
		if ($remembered['state'] === IdempotentAnswerStoreInterface::TAKEN) {
			throw new IdempotencyConflictException(message: 'This Idempotency-Key was already used for another create.');
		}

		if ($remembered['state'] === IdempotentAnswerStoreInterface::REMEMBERED && $remembered['answer'] !== null) {
			return ['answer' => $remembered['answer'], 'replayed' => true];
		}

		return ['answer' => $create(), 'replayed' => false];
	}//end answerOnce()

	/**
	 * The user a stored answer is bound to; an anonymous call binds to a marker.
	 *
	 * @return string The subject.
	 */
	private function subject(): string {
		$user = $this->userSession?->getUser();
		if ($user === null) {
			return 'anonymous';
		}

		return 'user:' . $user->getUID();
	}//end subject()
}//end class
