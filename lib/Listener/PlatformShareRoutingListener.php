<?php

/**
 * A share made from the platform's own sharing surface on an object's folder passes the platform share gate.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/platform-share-provider/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use InvalidArgumentException;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Sharing\PlatformShareGate;
use OCA\OpenRegister\Service\Sharing\PlatformSharePermissions;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Files\Folder;
use OCP\IRequest;
use OCP\Share\Events\BeforeShareCreatedEvent;
use OCP\Share\IShare;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Routes a share created through the platform sharing API on an object folder through the gate.
 *
 * An object grant already is a core folder share on the object's folder, so
 * the object's own share list and the platform's lists show the same row:
 * one model, no second store (design D-1). What the platform surface lacked
 * was the gate. A share created there on an object's folder now has to pass
 * the schema's opt-in (design D-3) and the explicit permission mapping
 * (design D-2); a refusal is set as the event's error, which core answers
 * by not creating the share, naming the reason.
 *
 * Only the platform sharing API is gated. OpenRegister's own grant, link and
 * sharer-view writes create core shares on the same folders through their
 * own routes and keep their own checks.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/platform-share-provider/spec.md
 */
final class PlatformShareRoutingListener implements IEventListener {

	/**
	 * The request path of the platform sharing API.
	 *
	 * @var string
	 */
	public const PLATFORM_SHARE_API = '/apps/files_sharing/api/';

	/**
	 * The shape of an object folder's name: the object's uuid.
	 *
	 * @var string
	 */
	private const UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

	/**
	 * The refusal when the record is not offered for platform sharing.
	 *
	 * @var string
	 */
	private const NOT_OFFERED = 'This record is not offered for sharing here';

	/**
	 * The permission mapping.
	 *
	 * @var PlatformSharePermissions
	 */
	private readonly PlatformSharePermissions $permissions;

	/**
	 * The schema's opt-in, resolved on the first platform share it judges.
	 *
	 * @var PlatformShareGate|null
	 */
	private ?PlatformShareGate $gate = null;

	/**
	 * Constructor.
	 *
	 * The gate comes from the container on first use, not here: Nextcloud
	 * builds this listener for EVERY share created on the instance, and the
	 * gate's graph is ~13 ms of construction, while only a share created
	 * through OpenRegister's own share API reaches it.
	 *
	 * @param IRequest                      $request     The request the share is created in.
	 * @param MagicMapperInterface          $objects     Finds the object a folder belongs to.
	 * @param SchemaMapperInterface         $schemas     Loads the object's schema.
	 * @param ContainerInterface            $container   Resolves the schema's opt-in.
	 * @param LoggerInterface               $logger      Where an unreadable folder is reported.
	 * @param PlatformSharePermissions|null $permissions The permission mapping; the default one when null.
	 *
	 * @spec openspec/specs/platform-share-provider/spec.md
	 */
	public function __construct(
		private readonly IRequest $request,
		private readonly MagicMapperInterface $objects,
		private readonly SchemaMapperInterface $schemas,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
		?PlatformSharePermissions $permissions = null,
	) {
		$this->permissions = ($permissions ?? new PlatformSharePermissions());
	}//end __construct()

	/**
	 * The schema's opt-in.
	 *
	 * @return PlatformShareGate The gate.
	 *
	 * @spec openspec/specs/platform-share-provider/spec.md
	 */
	private function gate(): PlatformShareGate {
		return $this->gate ??= $this->container->get(PlatformShareGate::class);
	}//end gate()

	/**
	 * Refuse a platform share of an object folder the gate does not admit.
	 *
	 * @param Event $event The share about to be created.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/platform-share-provider/spec.md#requirement-an-object-share-is-a-nextcloud-share-req-psh-001
	 * @spec openspec/specs/platform-share-provider/spec.md#requirement-permission-bits-map-explicitly-and-an-unmapped-bit-is-refused-req-psh-002
	 */
	#[\Override]
	public function handle(Event $event): void {
		if (($event instanceof BeforeShareCreatedEvent) === false || $this->fromPlatformSurface() === false) {
			return;
		}

		$share = $event->getShare();
		try {
			$object = $this->objectOf(share: $share);
		} catch (Throwable $e) {
			// Fail closed: when we cannot tell whether the folder belongs to an
			// object, the share is refused rather than created ungated.
			$this->logger->warning(
				message: '[PlatformShareRoutingListener] Could not tell whether a shared folder belongs to an object',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()]
			);
			$this->refuse(event: $event, reason: self::NOT_OFFERED);
			return;
		}

		if ($object === null) {
			return;
		}

		$this->refuseWhenRefused(event: $event, object: $object);
	}//end handle()

	/**
	 * Refuses the share when the object's sharing rules refuse it.
	 *
	 * @param BeforeShareCreatedEvent $event  The share about to be created.
	 * @param ObjectEntity            $object The object the shared folder belongs to.
	 *
	 * @return void
	 */
	private function refuseWhenRefused(BeforeShareCreatedEvent $event, ObjectEntity $object): void {
		$refusal = $this->refusal(object: $object, permissions: (int)$event->getShare()->getPermissions());
		if ($refusal !== null) {
			$this->refuse(event: $event, reason: $refusal);
		}
	}//end refuseWhenRefused()

	/**
	 * Refuse the share. Core only throws the error when propagation is stopped
	 * as well (`Share20\Manager::createShare()`); an error alone is ignored and
	 * the share is created ungated (measured live, 5 Dec 2026).
	 *
	 * @param BeforeShareCreatedEvent $event  The share about to be created.
	 * @param string                  $reason Why it is refused.
	 *
	 * @return void
	 */
	private function refuse(BeforeShareCreatedEvent $event, string $reason): void {
		$event->setError($reason);
		$event->stopPropagation();
	}//end refuse()

	/**
	 * Why the gate refuses this share, or null when it admits it.
	 *
	 * The schema's opt-in first, then every permission bit, the order the gate itself checks in.
	 *
	 * @param ObjectEntity $object      The object whose folder is shared.
	 * @param int          $permissions The share's permission bitmask.
	 *
	 * @return string|null The refusal, or null.
	 *
	 * @spec openspec/specs/platform-share-provider/spec.md
	 */
	public function refusal(ObjectEntity $object, int $permissions): ?string {
		$schema = $this->schemaOf(object: $object);
		if ($schema === null || $this->gate()->isOffered(schema: $schema) === false) {
			return self::NOT_OFFERED;
		}

		try {
			$this->permissions->verbsFor(permissions: $permissions);
		} catch (InvalidArgumentException $e) {
			return $e->getMessage();
		}

		return null;
	}//end refusal()

	/**
	 * Whether the request is the platform sharing API.
	 *
	 * @return bool
	 */
	private function fromPlatformSurface(): bool {
		try {
			return str_contains((string)$this->request->getPathInfo(), self::PLATFORM_SHARE_API) === true;
		} catch (Throwable $e) {
			return false;
		}
	}//end fromPlatformSurface()

	/**
	 * The object whose own folder the share is on, or null for any other node.
	 *
	 * The folder is named by the object's uuid; it is the object's folder only
	 * when that object records this very folder, so a user's own folder that
	 * happens to carry a uuid as its name is never taken for one.
	 *
	 * @param IShare $share The share.
	 *
	 * @return ObjectEntity|null
	 *
	 * @throws Throwable When the node or the object lookup cannot be read; the caller refuses the share.
	 */
	private function objectOf(IShare $share): ?ObjectEntity {
		$node = $share->getNode();
		if (($node instanceof Folder) === false || preg_match(self::UUID, (string)$node->getName()) !== 1) {
			return null;
		}

		return $this->objectOwning(folder: $node);
	}//end objectOf()

	/**
	 * The stored object whose folder this is, named after the object's uuid.
	 *
	 * @param Folder $folder The shared folder.
	 *
	 * @return ObjectEntity|null The object, or null when none owns the folder.
	 */
	private function objectOwning(Folder $folder): ?ObjectEntity {
		foreach ($this->objects->findStoredAcrossAllMagicTables(uuids: [(string)$folder->getName()]) as $object) {
			if ((string)$object->getFolder() === (string)$folder->getId()) {
				return $object;
			}
		}

		return null;
	}//end objectOwning()

	/**
	 * The object's schema, or null when it cannot be loaded.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return Schema|null
	 */
	private function schemaOf(ObjectEntity $object): ?Schema {
		try {
			return $this->schemas->find(id: (string)$object->getSchema());
		} catch (Throwable $e) {
			return null;
		}
	}//end schemaOf()
}//end class
