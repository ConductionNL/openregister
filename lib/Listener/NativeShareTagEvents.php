<?php

/**
 * Describes share and tag events for the flow engine: the trigger id and its payload.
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
 * @spec openspec/specs/flow-share-tag-triggers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCP\EventDispatcher\Event;
use OCP\Share\Events\ShareCreatedEvent;
use OCP\Share\Events\ShareDeletedEvent;
use OCP\Share\IShare;
use OCP\SystemTag\ISystemTagManager;
use OCP\SystemTag\TagAssignedEvent;
use OCP\SystemTag\TagUnassignedEvent;
use Throwable;

/**
 * The trigger id and payload of a share or tag event.
 *
 * @spec openspec/specs/flow-share-tag-triggers/spec.md#requirement-flows-fire-on-native-share-and-tag-events-req-st-001
 */
final class NativeShareTagEvents {

	/**
	 * Constructor.
	 *
	 * @param ISystemTagManager $tagManager Resolves a tag event's ids to names.
	 */
	public function __construct(
		private readonly ISystemTagManager $tagManager,
	) {
	}//end __construct()

	/**
	 * The trigger id and payload of a share or tag event, or null for another event.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return array{0: string, 1: array<string, mixed>}|null
	 *
	 * @spec openspec/specs/flow-share-tag-triggers/spec.md#requirement-flows-fire-on-native-share-and-tag-events-req-st-001
	 */
	public function describe(Event $event): ?array {
		return $this->describeShare(event: $event) ?? $this->describeTag(event: $event);
	}//end describe()

	/**
	 * The trigger id and payload of a share event, or null for another event.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return array{0: string, 1: array<string, mixed>}|null
	 */
	private function describeShare(Event $event): ?array {
		if ($event instanceof ShareCreatedEvent) {
			return ['share.created', $this->sharePayload(share: $event->getShare())];
		}

		if ($event instanceof ShareDeletedEvent) {
			return ['share.deleted', $this->sharePayload(share: $event->getShare())];
		}

		return null;
	}//end describeShare()

	/**
	 * The trigger id and payload of a tag event, or null for another event.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return array{0: string, 1: array<string, mixed>}|null
	 */
	private function describeTag(Event $event): ?array {
		if ($event instanceof TagAssignedEvent) {
			return ['tag.assigned', $this->tagPayload(event: $event)];
		}

		if ($event instanceof TagUnassignedEvent) {
			return ['tag.unassigned', $this->tagPayload(event: $event)];
		}

		return null;
	}//end describeTag()

	/**
	 * The payload describing a share event.
	 *
	 * @param IShare $share The share the event is about.
	 *
	 * @return array<string, mixed> The share payload.
	 */
	private function sharePayload(IShare $share): array {
		return NativePayloadFields::read(
			readers: [
				'shareId' => static fn (): string => (string)$share->getId(),
				'nodeId' => static fn (): int => $share->getNodeId(),
				'shareType' => static fn (): int => (int)$share->getShareType(),
				'sharedWith' => static fn (): string => (string)$share->getSharedWith(),
				'path' => static fn (): string => $share->getNode()->getPath(),
			]
		);
	}//end sharePayload()

	/**
	 * The payload describing a tag assign/unassign event.
	 *
	 * @param TagAssignedEvent|TagUnassignedEvent $event The tag event.
	 *
	 * @return array<string, mixed> The tag payload.
	 */
	private function tagPayload(TagAssignedEvent|TagUnassignedEvent $event): array {
		return NativePayloadFields::read(
			readers: [
				'objectType' => static fn (): string => $event->getObjectType(),
				'objectIds' => static fn (): array => $event->getObjectIds(),
				'tags' => fn (): array => $this->tagRows(tagIds: $event->getTags()),
			]
		);
	}//end tagPayload()

	/**
	 * The tags of a tag event as id and name; the event carries only ids.
	 *
	 * A tag deleted before the flow runs keeps its id with a null name.
	 *
	 * @param array<int> $tagIds The event's tag ids.
	 *
	 * @return list<array{id: string, name: string|null}> The tags.
	 *
	 * @spec openspec/specs/flow-share-tag-triggers/spec.md#requirement-flows-fire-on-native-share-and-tag-events-req-st-001
	 */
	private function tagRows(array $tagIds): array {
		$names = [];
		try {
			foreach ($this->tagManager->getTagsByIds($tagIds) as $tag) {
				$names[$tag->getId()] = $tag->getName();
			}
		} catch (Throwable $e) {
			$names = [];
		}

		$rows = [];
		foreach ($tagIds as $tagId) {
			$rows[] = ['id' => (string) $tagId, 'name' => $names[(string) $tagId] ?? null];
		}

		return $rows;
	}//end tagRows()
}//end class
