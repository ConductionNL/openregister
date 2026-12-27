<?php

/**
 * OpenRegister Talk room links
 *
 * The room reads and writes TalkLinksController answers, so the controller
 * names one collaborator instead of the link and creation value objects.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\TalkLink;
use OCA\OpenRegister\Service\TalkLink\LinkedObject;
use OCA\OpenRegister\Service\TalkLink\RoomCreation;
use OCA\OpenRegister\Service\TalkLinkServiceInterface;

/**
 * Links an existing Talk room to an object, or creates a room and links it.
 *
 * @spec openspec/specs/integration-talk/spec.md
 */
final class TalkRoomLinks {
	/**
	 * Constructor.
	 *
	 * @param TalkLinkServiceInterface $talkLinkService The Talk link service.
	 */
	public function __construct(
		private readonly TalkLinkServiceInterface $talkLinkService,
	) {
	}//end __construct()

	/**
	 * Whether Nextcloud Talk is installed and enabled.
	 *
	 * @return bool True when Talk is available.
	 */
	public function isAvailable(): bool
	{
		return $this->talkLinkService->isTalkAvailable();
	}//end isAvailable()

	/**
	 * The rooms linked to an object.
	 *
	 * @param string $uuid The object UUID.
	 *
	 * @return array The linked rooms.
	 */
	public function linkedTo(string $uuid): array
	{
		return $this->talkLinkService->getLinkedRooms($uuid);
	}//end linkedTo()

	/**
	 * Remove the link between an object and a room.
	 *
	 * @param string $uuid      The object UUID.
	 * @param string $roomToken The room token.
	 *
	 * @return void
	 */
	public function unlink(string $uuid, string $roomToken): void
	{
		$this->talkLinkService->unlinkRoom($uuid, $roomToken);
	}//end unlink()

	/**
	 * The rooms the current user can link.
	 *
	 * @param string|null $search Optional room name filter.
	 *
	 * @return array The rooms.
	 */
	public function availableFor(?string $search): array
	{
		return $this->talkLinkService->getAvailableRoomsForUser($search);
	}//end availableFor()

	/**
	 * Link an existing room to the object.
	 *
	 * @param ObjectEntity $object    The object.
	 * @param string       $roomToken The room token.
	 *
	 * @return TalkLink The created link.
	 */
	public function link(ObjectEntity $object, string $roomToken): TalkLink
	{
		return $this->talkLinkService->linkRoom($this->linkedObject(object: $object), $roomToken);
	}//end link()

	/**
	 * Create a room and link it to the object.
	 *
	 * @param ObjectEntity $object      The object.
	 * @param string       $name        The room name.
	 * @param string|null  $description The room description.
	 * @param int          $roomType    The Talk room type.
	 *
	 * @return TalkLink The created link.
	 */
	public function create(ObjectEntity $object, string $name, ?string $description, int $roomType): TalkLink
	{
		return $this->talkLinkService->createAndLinkRoom(
			new RoomCreation(
				object: $this->linkedObject(object: $object),
				roomName: $name,
				description: $description,
				roomType: $roomType
			)
		);
	}//end create()

	/**
	 * The object as the link service names it.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return LinkedObject The linked object.
	 */
	private function linkedObject(ObjectEntity $object): LinkedObject
	{
		return new LinkedObject(objectUuid: $object->getUuid(), registerId: (int)$object->getRegister(), schemaId: (int)$object->getSchema());
	}//end linkedObject()
}//end class
