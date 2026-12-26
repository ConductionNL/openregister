<?php

/**
 * Describes file and user events for the flow engine: the trigger id and its payload.
 *
 * Split out of {@see NativeFlowTriggerListener}, which fires these events into the flow engine.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-native-triggers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCP\EventDispatcher\Event;
use OCP\Files\Events\Node\AbstractNodeEvent;
use OCP\Files\Events\Node\NodeCreatedEvent;
use OCP\Files\Events\Node\NodeDeletedEvent;
use OCP\Files\Events\Node\NodeWrittenEvent;
use OCP\Files\Node;
use OCP\User\Events\UserCreatedEvent;
use OCP\User\Events\UserDeletedEvent;

/**
 * The trigger id and payload of a file or user event.
 *
 * @spec openspec/specs/flow-native-triggers/spec.md
 */
final class NativeFileUserEvents {

	/**
	 * The trigger id and payload of a file or user event, or null for another event.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return array{0: string, 1: array<string, mixed>}|null
	 *
	 * @spec openspec/specs/flow-native-triggers/spec.md
	 */
	public function describe(Event $event): ?array {
		return $this->describeFile(event: $event) ?? $this->describeUser(event: $event);
	}//end describe()

	/**
	 * The trigger id and payload of a file event, or null for another event.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return array{0: string, 1: array<string, mixed>}|null
	 */
	private function describeFile(Event $event): ?array {
		$id = match (true) {
			$event instanceof NodeCreatedEvent => 'file.created',
			$event instanceof NodeWrittenEvent => 'file.updated',
			$event instanceof NodeDeletedEvent => 'file.deleted',
			default => null,
		};
		if ($id === null || ($event instanceof AbstractNodeEvent) === false) {
			return null;
		}

		return [$id, $this->filePayload(node: $event->getNode())];
	}//end describeFile()

	/**
	 * The trigger id and payload of a user event, or null for another event.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return array{0: string, 1: array<string, mixed>}|null
	 */
	private function describeUser(Event $event): ?array {
		if ($event instanceof UserCreatedEvent) {
			return ['user.created', ['uid' => $event->getUid()]];
		}

		if ($event instanceof UserDeletedEvent) {
			return ['user.deleted', ['uid' => $event->getUser()->getUID()]];
		}

		return null;
	}//end describeUser()

	/**
	 * The payload describing a file event.
	 *
	 * Each field is read defensively: a node in mid-delete can throw on some
	 * accessors, and losing the whole trigger over one unreadable field would be
	 * worse than a payload with a gap.
	 *
	 * @param Node $node The file or folder the event is about.
	 *
	 * @return array<string, mixed> The file payload.
	 */
	private function filePayload(Node $node): array {
		return NativePayloadFields::read(
			readers: [
				'fileId' => static fn (): int => $node->getId(),
				'path' => static fn (): string => $node->getPath(),
				'name' => static fn (): string => $node->getName(),
				'mimetype' => static fn (): string => $node->getMimetype(),
			]
		);
	}//end filePayload()
}//end class
