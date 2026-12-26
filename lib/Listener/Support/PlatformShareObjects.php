<?php

/**
 * The object a shared folder belongs to, and its schema, for the platform share gate.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener\Support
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

namespace OCA\OpenRegister\Listener\Support;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCP\Files\Folder;
use OCP\Share\IShare;
use Throwable;

/**
 * Finds the object whose folder a share names, and the schema it belongs to.
 *
 * Split from PlatformShareRoutingListener, which decides whether the share is refused.
 *
 * @spec openspec/specs/platform-share-provider/spec.md
 */
final class PlatformShareObjects {

	/**
	 * The shape of an object folder's name: the object's uuid.
	 *
	 * @var string
	 */
	private const UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

	/**
	 * Constructor.
	 *
	 * @param MagicMapperInterface  $objects Finds the object a folder belongs to.
	 * @param SchemaMapperInterface $schemas Loads the object's schema.
	 *
	 * @spec openspec/specs/platform-share-provider/spec.md
	 */
	public function __construct(
		private readonly MagicMapperInterface $objects,
		private readonly SchemaMapperInterface $schemas,
	) {
	}//end __construct()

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
	 *
	 * @spec openspec/specs/platform-share-provider/spec.md
	 */
	public function objectOf(IShare $share): ?ObjectEntity {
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
	 *
	 * @spec openspec/specs/platform-share-provider/spec.md
	 */
	public function schemaOf(ObjectEntity $object): ?Schema {
		try {
			return $this->schemas->find(id: (string)$object->getSchema());
		} catch (Throwable $e) {
			return null;
		}
	}//end schemaOf()
}//end class
