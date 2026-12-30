<?php

/**
 * Finds the object a platform share's folder belongs to, and that object's schema.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sharing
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

namespace OCA\OpenRegister\Service\Sharing;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCP\Files\Folder;
use OCP\Share\IShare;
use Throwable;

/**
 * Looks up the object behind a shared folder, and an object's schema.
 *
 * An object's folder is named after the object's UUID, so a share on a folder
 * with any other name is not a share on an object. The lookup throws when the
 * object tables cannot be read; the caller decides what that means.
 *
 * @spec openspec/specs/platform-share-provider/spec.md
 */
final class PlatformShareObjects {

	/**
	 * What an object folder's name looks like.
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
	 * The object whose folder a share is on, or null when it is not an object folder.
	 *
	 * @param IShare $share The share being created.
	 *
	 * @return ObjectEntity|null The object, or null.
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
	 * The object that owns a folder, matched on its UUID and its recorded folder id.
	 *
	 * @param Folder $folder The folder named after an object's UUID.
	 *
	 * @return ObjectEntity|null The owning object, or null.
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
	 * The schema of an object, or null when it cannot be loaded.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return Schema|null The schema, or null.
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
