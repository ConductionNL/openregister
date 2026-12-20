<?php

/**
 * OpenRegister TalkRoomRequest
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
use OCA\OpenRegister\Service\TalkLink\LinkedObject;
use OCA\OpenRegister\Service\TalkLink\RoomCreation;
use OCP\IRequest;

/**
 * The Talk room a link request names: the object it links to, and for a new
 * room its `name`, optional `description` and `type`, read from the request.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
 */
final class TalkRoomRequest {
	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request whose parameters are read.
	 */
	public function __construct(
		private readonly IRequest $request,
	) {
	}//end __construct()

	/**
	 * The object a room is linked to, as the Talk link service takes it.
	 *
	 * @param ObjectEntity $object The resolved object.
	 *
	 * @return LinkedObject The linked object.
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-1
	 */
	public function linkedObject(ObjectEntity $object): LinkedObject {
		return new LinkedObject(objectUuid: $object->getUuid(), registerId: (int)$object->getRegister(), schemaId: (int)$object->getSchema());
	}//end linkedObject()

	/**
	 * The room to create and link to the object, or null when the request names no room `name`.
	 *
	 * @param ObjectEntity $object The resolved object.
	 *
	 * @return RoomCreation|null The room creation, or null without a name.
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-1
	 */
	public function creation(ObjectEntity $object): ?RoomCreation {
		$name = trim((string)$this->request->getParam('name', ''));
		if ($name === '') {
			return null;
		}

		return new RoomCreation(
			object: $this->linkedObject(object: $object),
			roomName: $name,
			description: (new LinkedSourceActions(request: $this->request))->optionalString(param: 'description'),
			roomType: $this->roomType()
		);
	}//end creation()

	/**
	 * The room type the `type` param asks for; 2 (group) when absent.
	 *
	 * @return int The Talk room type.
	 */
	private function roomType(): int {
		$type = $this->request->getParam('type');
		if ($type === null) {
			return 2;
		}

		return (int)$type;
	}//end roomType()
}//end class
