<?php

/**
 * An Idempotency-Key reserved for one integration create.
 *
 * It holds the answer store together with the key's scope and the caller's
 * binding, so the steps that answer a reserved create speak about "this key"
 * instead of passing the store and the slot along.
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

/**
 * One reserved key: what the store remembers of it, remembering an answer, releasing it.
 *
 * @spec openspec/specs/integration-registry/spec.md
 */
final class IdempotencyReservation {
	/**
	 * Constructor.
	 *
	 * @param IdempotentAnswerStoreInterface $store   Remembers answers and releases keys.
	 * @param string                         $scope   The scope the key lives in.
	 * @param string                         $key     The Idempotency-Key.
	 * @param string                         $binding The caller's binding (user and payload).
	 *
	 * @spec openspec/specs/integration-registry/spec.md
	 */
	public function __construct(
		private readonly IdempotentAnswerStoreInterface $store,
		public readonly string $scope,
		public readonly string $key,
		public readonly string $binding,
	) {
	}//end __construct()

	/**
	 * Reserve the key in the store.
	 *
	 * @return bool False when another create holds the key.
	 *
	 * @spec openspec/specs/integration-registry/spec.md
	 */
	public function reserve(): bool {
		return $this->store->tryReserve(scope: $this->scope, key: $this->key);
	}//end reserve()

	/**
	 * What the store remembers of the key for this binding.
	 *
	 * @return array{state: string, answer: array<mixed>|null} The state and, when remembered, the answer.
	 *
	 * @spec openspec/specs/integration-registry/spec.md
	 */
	public function remembered(): array {
		return $this->store->remembered(scope: $this->scope, key: $this->key, binding: $this->binding);
	}//end remembered()

	/**
	 * Remember an answer under the key.
	 *
	 * @param array<mixed> $answer The create's answer.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/integration-registry/spec.md
	 */
	public function remember(array $answer): void {
		$this->store->remember(scope: $this->scope, key: $this->key, binding: $this->binding, answer: $answer);
	}//end remember()

	/**
	 * Release the key.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/integration-registry/spec.md
	 */
	public function release(): void {
		$this->store->release(scope: $this->scope, key: $this->key);
	}//end release()
}//end class
