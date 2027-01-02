<?php

/**
 * Serves an object to the remote principal a federated grant names.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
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
 * @spec openspec/specs/object-level-sharing/spec.md#requirement-a-remote-principal-reads-the-object-it-was-granted
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use DateTime;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\AccessLinkReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Objects\ObjectAccess;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\Constants;
use OCP\Share\IManager;
use OCP\Share\IShare;
use Throwable;

/**
 * Reads one object for the holder of a federated grant's share token.
 *
 * A `remote` grant is an OCM share of the object's folder. Core hands its token
 * to the receiving instance and to nobody else, and the receiving instance uses
 * that same token to mount the folder. Presenting it here proves the same thing:
 * the caller is the instance the grant was made to, acting for that principal.
 *
 * The verdict is the grant's own: the share must be a remote type, live, on the
 * folder stored for its object, and carry read. The object is then served with
 * the projection a reader with no account gets ({@see AccessLinkReaderInterface::publish()}),
 * because a remote principal is in none of this instance's groups: a property
 * that needs a group stays out and an explicit-reveal value stays masked.
 *
 * @spec openspec/specs/object-level-sharing/spec.md#requirement-a-remote-principal-reads-the-object-it-was-granted
 */
class RemoteGrantObjectReader {

	/**
	 * Share types a remote principal is granted through.
	 *
	 * @var int[]
	 */
	private const REMOTE_SHARE_TYPES = [
		IShare::TYPE_REMOTE,
		IShare::TYPE_REMOTE_GROUP,
	];

	/**
	 * Constructor.
	 *
	 * @param IManager                  $shareManager Core's share manager: resolves the token.
	 * @param StoredFolderShares        $folders      Admits a share only on the folder stored for its object.
	 * @param ObjectOperationsInterface $objects      The object read path.
	 * @param AccessLinkReaderInterface $projection   The projection a reader without an account gets.
	 */
	public function __construct(
		private readonly IManager $shareManager,
		private readonly StoredFolderShares $folders,
		private readonly ObjectOperationsInterface $objects,
		private readonly AccessLinkReaderInterface $projection,
	) {
	}//end __construct()

	/**
	 * The object a federated grant's token opens, or null for every refusal alike.
	 *
	 * @param string $token The share token the receiving instance holds.
	 *
	 * @return array<string, mixed>|null `{ object, permissions, grantee }`, or null.
	 *
	 * @spec openspec/specs/object-level-sharing/spec.md#requirement-a-remote-principal-reads-the-object-it-was-granted
	 */
	public function read(string $token): ?array {
		$share = $this->remoteShare(token: $token);
		if ($share === null) {
			return null;
		}

		$uuid = $this->admittedUuid(share: $share);
		if ($uuid === null) {
			return null;
		}

		$object = $this->liveObject(uuid: $uuid);
		if ($object === null) {
			return null;
		}

		return $this->grant(share: $share, object: $object);
	}//end read()

	/**
	 * The answer for a granted object: its published form, the share's permissions and its grantee.
	 *
	 * @param IShare       $share  The live remote share.
	 * @param ObjectEntity $object The live object it grants.
	 *
	 * @return array<string, mixed> `{ object, permissions, grantee }`.
	 */
	private function grant(IShare $share, ObjectEntity $object): array {
		return [
			'object'      => $this->projection->publish(object: $object),
			'permissions' => $share->getPermissions(),
			'grantee'     => $share->getSharedWith(),
		];
	}//end grant()

	/**
	 * The uuid of the object a share grants, when its folder admits it; else null.
	 *
	 * @param IShare $share The live remote share.
	 *
	 * @return string|null The object uuid, or null.
	 */
	private function admittedUuid(IShare $share): ?string {
		$uuid = (new ShareGrantAttributes())->objectUuidOf(share: $share);
		if ($uuid === null || $this->folders->admitted(candidates: [[$uuid, $share]]) === []) {
			return null;
		}

		return $uuid;
	}//end admittedUuid()

	/**
	 * The live remote share behind a token that carries read, or null.
	 *
	 * @param string $token The share token.
	 *
	 * @return IShare|null The share, or null.
	 */
	private function remoteShare(string $token): ?IShare {
		if (trim($token) === '') {
			return null;
		}

		try {
			$share = $this->shareManager->getShareByToken($token);
		} catch (Throwable) {
			// Unknown, deleted or otherwise unreadable: the same null as every refusal.
			return null;
		}

		if ($this->isLiveRemoteRead(share: $share) === false) {
			return null;
		}

		return $share;
	}//end remoteShare()

	/**
	 * Whether a share is a remote (federated) share that carries read and has not expired.
	 *
	 * @param IShare $share The share behind the token.
	 *
	 * @return bool
	 */
	private function isLiveRemoteRead(IShare $share): bool {
		if (in_array($share->getShareType(), self::REMOTE_SHARE_TYPES, true) === false) {
			// A link or mail share token is a bearer capability decided on its own
			// entry point; it never opens an object here.
			return false;
		}

		if (($share->getPermissions() & Constants::PERMISSION_READ) === 0) {
			return false;
		}

		$expires = $share->getExpirationDate();

		return $expires === null || $expires >= new DateTime();
	}//end isLiveRemoteRead()

	/**
	 * The object, or null when it is gone or deleted.
	 *
	 * @param string $uuid The object.
	 *
	 * @return ObjectEntity|null The object, or null.
	 */
	private function liveObject(string $uuid): ?ObjectEntity {
		// RBAC and tenancy are off on purpose: the grant above IS the verdict,
		// and a remote principal has no session or organisation here to judge.
		$object = null;
		try {
			$object = $this->objects->find(id: $uuid, options: new ObjectFindOptions(render: false, audit: false), access: ObjectAccess::Unscoped);
		} catch (Throwable) {
			// Gone or unreadable: the same null as every other refusal.
		}

		if ($object instanceof ObjectEntity && $object->isSoftDeleted() === false) {
			return $object;
		}

		return null;
	}//end liveObject()
}//end class
