<?php

/**
 * Does the planned writes of a write-file step as the acting user.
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
 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\IUser;
use RuntimeException;

/**
 * Does the planned writes of a write-file step as the acting user.
 *
 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
 */
final class WriteFileRunner {
	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objects Runs the writes as the acting user.
	 * @param WriteFileStore            $store   Writes the files.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
		private readonly WriteFileStore $store,
	) {
	}//end __construct()

	/**
	 * Do every planned write as the acting user.
	 *
	 * @param array<int|string, array{uuid: string, name: string, content: string, share: bool}> $writes The planned writes.
	 * @param IUser                                                                           $actor  The acting user.
	 *
	 * @return array<int|string, array{id: int, name: string}> The written file per item index.
	 *
	 * @throws RuntimeException When any write cannot be done.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-a-node-that-cannot-run-says-so
	 */
	public function run(array $writes, IUser $actor): array {
		return $this->objects->runAs($actor, fn (): array => $this->writeAll(writes: $writes, actor: $actor));
	}//end run()

	/**
	 * Do the planned writes in order.
	 *
	 * @param array<int|string, array{uuid: string, name: string, content: string, share: bool}> $writes The planned writes.
	 * @param IUser                                                                           $actor  The acting user.
	 *
	 * @return array<int|string, array{id: int, name: string}>
	 */
	private function writeAll(array $writes, IUser $actor): array {
		$outputs = [];
		foreach ($writes as $index => $write) {
			$outputs[$index] = $this->store->write(write: $write, actor: $actor);
		}

		return $outputs;
	}//end writeAll()
}//end class
