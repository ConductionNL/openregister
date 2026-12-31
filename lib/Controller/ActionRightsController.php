<?php

/**
 * ActionRightsController: administrators read and change Open Register's action rights.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-the-action-rights-are-administered-and-published
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use InvalidArgumentException;
use OCA\OpenRegister\Controller\Support\AdministratorOnlyGate;
use OCA\OpenRegister\Kernel\Contracts\AdminSettingDelegation;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\Core\ActionRightsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\NodeRightsMapInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * `GET` and `PUT /api/settings/action-rights`: the action matrix, including the
 * rights flow steps need, and the administrator's map of node type to right.
 */
class ActionRightsController extends Controller {

	/**
	 * The 403 message for a caller who is not an administrator.
	 *
	 * @var string
	 */
	private const ADMIN_ONLY = 'Only administrators may read or change the action rights.';

	/**
	 * Constructor.
	 *
	 * @param IRequest               $request    The request.
	 * @param AdministratorOnlyGate  $gate       Refuses a caller who is not an administrator.
	 * @param ActionRightsInterface  $catalogue  The action rights and their groups.
	 * @param NodeRightsMapInterface $nodeRights The administrator's map of node type to right.
	 */
	public function __construct(
		IRequest $request,
		private readonly AdministratorOnlyGate $gate,
		private readonly ActionRightsInterface $catalogue,
		private readonly NodeRightsMapInterface $nodeRights,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Every action right with its groups, and the node map.
	 *
	 * @return JSONResponse `{actions: [{action, app, description, nodeTypes, groups}], nodeRights: {type: right|null}}`.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-the-action-rights-are-administered-and-published
	 */
	#[AuthorizedAdminSetting(settings: AdminSettingDelegation::OPEN_REGISTER_ADMIN)]
	public function index(): JSONResponse {
		return ($this->gate->refusal(forbidden: self::ADMIN_ONLY) ?? $this->current());
	}//end index()

	/**
	 * Change the groups of action rights and the node map.
	 *
	 * Body: `{groups?: {action: [group, ...]}, nodeRights?: {type: right|null}}`.
	 * The node map is written first, so a right it introduces can be granted in
	 * the same request. An unknown action or a malformed map is refused with 400
	 * naming it, and nothing is written.
	 *
	 * @return JSONResponse The rights as index() answers them, or 400.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-the-action-rights-are-administered-and-published
	 */
	#[AuthorizedAdminSetting(settings: AdminSettingDelegation::OPEN_REGISTER_ADMIN)]
	public function update(): JSONResponse {
		$refusal = $this->gate->refusal(forbidden: self::ADMIN_ONLY);
		if ($refusal !== null) {
			return $refusal;
		}

		$groups = $this->request->getParam('groups', []);
		$map    = $this->request->getParam('nodeRights');
		if (is_array($groups) === false) {
			return new JSONResponse(['error' => '"groups" must be an object of action to group ids.'], Http::STATUS_BAD_REQUEST);
		}

		return $this->storedRights(groups: $groups, map: $map) ?? $this->current();
	}//end update()

	/**
	 * Store the node map (when given) and the action groups; a refused value
	 * puts the previous node map back.
	 *
	 * @param array $groups The action to group ids.
	 * @param mixed $map    The node rights map, or null to leave it as it is.
	 *
	 * @return JSONResponse|null The 400 for a refused value, or null when both were stored.
	 */
	private function storedRights(array $groups, mixed $map): ?JSONResponse {
		$previousMap = $this->nodeRights->adminMap();
		try {
			if ($map !== null) {
				$this->nodeRights->setAdminMap(map: self::validMap(map: $map));
			}

			$this->catalogue->setGroups(groups: $groups);
		} catch (InvalidArgumentException $e) {
			$this->nodeRights->setAdminMap(map: $previousMap);
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}

		return null;
	}//end storedRights()

	/**
	 * The rights and the node map.
	 *
	 * @return JSONResponse
	 */
	private function current(): JSONResponse {
		return new JSONResponse(
			[
				'actions' => $this->catalogue->actionsWithGroups(),
				'nodeRights' => (object) $this->nodeRights->adminMap(),
			]
		);
	}//end current()

	/**
	 * The node map as sent, refused when malformed.
	 *
	 * @param mixed $map The `nodeRights` parameter.
	 *
	 * @return array<string, string|null>
	 *
	 * @throws InvalidArgumentException Naming the entry that is not a node type mapped to a `flow.node.` right or null.
	 */
	private static function validMap(mixed $map): array {
		if (is_array($map) === false) {
			throw new InvalidArgumentException('"nodeRights" must be an object of node type to right.');
		}

		$valid = [];
		foreach ($map as $type => $right) {
			if (self::isValidEntry(type: $type, right: $right) === false) {
				throw new InvalidArgumentException(
					sprintf('Node type "%s" must map to a right starting with "%s", or to null.', (string) $type, NodeRightsMapInterface::RIGHT_PREFIX)
				);
			}

			$valid[$type] = $right;
		}

		return $valid;
	}//end validMap()

	/**
	 * Whether a node type maps to a valid right: a `flow.node.` right, or null.
	 *
	 * @param mixed $type  The node type.
	 * @param mixed $right The mapped right.
	 *
	 * @return bool True when the entry is valid.
	 */
	private static function isValidEntry(mixed $type, mixed $right): bool {
		if (is_string($type) === false || trim($type) === '') {
			return false;
		}

		return $right === null || self::isRight(right: $right) === true;
	}//end isValidEntry()

	/**
	 * Whether a value is a right: the node prefix followed by a name.
	 *
	 * @param mixed $right The value.
	 *
	 * @return bool True for a right.
	 */
	private static function isRight(mixed $right): bool {
		return is_string($right) === true
			&& str_starts_with($right, NodeRightsMapInterface::RIGHT_PREFIX) === true
			&& strlen($right) > strlen(NodeRightsMapInterface::RIGHT_PREFIX);
	}//end isRight()
}//end class
