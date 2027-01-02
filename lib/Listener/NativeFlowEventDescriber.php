<?php

/**
 * Describes a native Nextcloud event as a flow trigger id and payload.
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
use OCP\SystemTag\ISystemTagManager;
use OCP\User\Events\UserCreatedEvent;
use OCP\User\Events\UserDeletedEvent;

/**
 * The trigger id and payload of each native file, user, share and tag event a
 * flow can fire on, kept apart from the listener that queues the run.
 *
 * @spec openspec/specs/flow-native-triggers/spec.md
 */
final class NativeFlowEventDescriber {

	/**
	 * Reads the fields of a payload, leaving out the unreadable ones.
	 *
	 * @var EventPayloadReader
	 */
	private readonly EventPayloadReader $reader;

	/**
	 * Describes the share and tag events.
	 *
	 * @var NativeShareTagDescriber
	 */
	private readonly NativeShareTagDescriber $shareTag;

	/**
	 * Constructor.
	 *
	 * @param ISystemTagManager $tagManager Names the tags of a tag event.
	 *
	 * @return void
	 */
	public function __construct(
		ISystemTagManager $tagManager,
	) {
		$this->reader   = new EventPayloadReader();
		$this->shareTag = new NativeShareTagDescriber(tagManager: $tagManager, reader: $this->reader);
	}//end __construct()

	/**
	 * The trigger id and payload for a native event, or `[null, []]` when the
	 * event is not one this listener fires.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return array{0: string|null, 1: array} The trigger id and its payload.
	 *
	 * @spec openspec/specs/flow-native-triggers/spec.md
	 */
	public function describe(Event $event): array {
		return $this->describeFile(event: $event)
			?? $this->describeUser(event: $event)
			?? $this->shareTag->describeShare(event: $event)
			?? $this->shareTag->describeTag(event: $event)
			?? [null, []];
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
		return $this->reader->readEach(
			readers: [
				'fileId' => static fn (): int => $node->getId(),
				'path' => static fn (): string => $node->getPath(),
				'name' => static fn (): string => $node->getName(),
				'mimetype' => static fn (): string => $node->getMimetype(),
			]
		);
	}//end filePayload()
}//end class
