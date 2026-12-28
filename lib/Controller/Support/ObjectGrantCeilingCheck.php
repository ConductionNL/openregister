<?php

/**
 * Object grant ceiling check — refuse a share, link or invitation beyond the granter's own rights.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-nobody-grants-a-right-they-do-not-hold-req-rah-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\GrantExceedsGranterException;
use OCA\OpenRegister\Service\Authorization\GrantedRight;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Judges a requested grant against the signed-in granter's own rights on the object.
 */
final class ObjectGrantCeilingCheck {
	/**
	 * The object action each platform permission bit gives, as the ceiling judges it.
	 *
	 * @var array<int, string>
	 */
	private const PERMISSION_ACTIONS = [1 => 'read', 2 => 'update', 4 => 'create', 8 => 'delete'];

	/**
	 * Constructor.
	 *
	 * @param ObjectSharingControllerServices $services The object sharing controller services.
	 */
	public function __construct(
		private readonly ObjectSharingControllerServices $services,
	) {
	}//end __construct()

	/**
	 * Refuse a share, link or invitation that gives an action the granter does not hold on this object.
	 *
	 * Each platform bit the request sets names an object action; the granter
	 * must hold every one of them on this object themselves (REQ-RAH-002), by
	 * the same evaluation as any read or write, owner rights included. An
	 * administrator may grant anything. Nobody signed in, or a schema that
	 * cannot be read, refuses: a grant is never stored on a guess. Without the
	 * ceiling wired (a hand-built controller) the share goes on to its own
	 * owner check.
	 *
	 * @param ObjectEntity $object      The object shared.
	 * @param int          $permissions The platform permission bitmask asked for.
	 *
	 * @return JSONResponse|null A 403 naming every excess right, or null when the grant may go on.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-nobody-grants-a-right-they-do-not-hold-req-rah-002
	 */
	public function refusal(ObjectEntity $object, int $permissions): ?JSONResponse {
		if ($this->services->ceilings->ceiling === null) {
			return null;
		}

		try {
			$this->assertWithin(object: $object, actions: $this->actionsOf(permissions: $permissions));
		} catch (GrantExceedsGranterException $refusal) {
			return new JSONResponse(data: $refusal->body(), statusCode: Http::STATUS_FORBIDDEN);
		} catch (\Throwable $e) {
			return $this->uncheckedRefusal(object: $object, error: $e);
		}

		return null;
	}//end refusal()

	/**
	 * The object actions the set bits of a permission bitmask name.
	 *
	 * @param int $permissions The platform permission bitmask.
	 *
	 * @return list<string> The actions, in bit order.
	 */
	private function actionsOf(int $permissions): array {
		$actions = [];
		foreach (self::PERMISSION_ACTIONS as $bit => $action) {
			if (($permissions & $bit) !== 0) {
				$actions[] = $action;
			}
		}

		return $actions;
	}//end actionsOf()

	/**
	 * Throw when the signed-in granter does not hold every action on the object; only called with the ceiling wired.
	 *
	 * @param ObjectEntity $object  The object shared.
	 * @param list<string> $actions The actions the grant gives.
	 *
	 * @return void
	 *
	 * @throws GrantExceedsGranterException When the grant exceeds the granter's rights, or nobody is signed in.
	 */
	private function assertWithin(ObjectEntity $object, array $actions): void {
		$granter = $this->services->ceilings->userSession?->getUser();
		$grants  = $this->grantedRights(object: $object, actions: $actions);
		if ($granter === null) {
			throw new GrantExceedsGranterException(excess: array_map(static fn (GrantedRight $grant): array => $grant->named(), $grants));
		}

		$this->services->ceilings->ceiling?->assertWithin(granter: $granter, grants: $grants);
	}//end assertWithin()

	/**
	 * The rights a grant of these actions on the object gives.
	 *
	 * @param ObjectEntity $object  The object shared.
	 * @param list<string> $actions The actions the grant gives.
	 *
	 * @return list<GrantedRight> One right per action.
	 */
	private function grantedRights(ObjectEntity $object, array $actions): array {
		$schema   = $this->services->lookup->catalog->schemas()->find(id: (int)$object->getSchema(), _multitenancy: false, _rbac: false);
		$register = (string)$object->getRegister();
		return array_map(
			static fn (string $action): GrantedRight => new GrantedRight(schema: $schema, action: $action, register: $register, object: $object),
			$actions
		);
	}//end grantedRights()

	/**
	 * The refusal when the grant could not be judged against the granter's rights; the cause is logged.
	 *
	 * @param ObjectEntity $object The object shared.
	 * @param \Throwable   $error  Why the grant could not be judged.
	 *
	 * @return JSONResponse A 403.
	 */
	private function uncheckedRefusal(ObjectEntity $object, \Throwable $error): JSONResponse {
		$this->services->logger->warning(
			message: '[ObjectSharingController] The grant could not be judged against the granter\'s rights; refused',
			context: ['object' => $object->getUuid(), 'error' => $error->getMessage()]
		);
		return new JSONResponse(data: ['error' => 'The grant could not be checked against your own rights'], statusCode: Http::STATUS_FORBIDDEN);
	}//end uncheckedRefusal()
}//end class
