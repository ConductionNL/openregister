<?php

/**
 * Turns a scanned retention row into the object it stands for.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Archival
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Archival;

use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;

/**
 * Loads the object a retention scan row names.
 */
class RetentionRowHydrator {

	/**
	 * @param ObjectReaderInterface $objectReader Reads a magic-table row unscoped.
	 */
	public function __construct(
		private readonly ObjectReaderInterface $objectReader,
	) {
	}//end __construct()

	/**
	 * Turn one scanned row into an object, or null when it cannot be read.
	 *
	 * 🔴 THE LEGACY ROW IS HYDRATED IN PLACE, NOT LOOKED UP.
	 * `MagicMapper::find()` without a register and schema searches the MAGIC
	 * tables only, so feeding it an id read out of the blob table looks the id
	 * up in a different id space entirely — it finds the wrong object or none
	 * at all. The row is already in hand; hydrate that.
	 *
	 * @param array<string, mixed> $source The source descriptor.
	 * @param array<string, mixed> $row    The scanned row.
	 *
	 * @return ObjectEntity|null The object, or null when it cannot be loaded.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) `Entity::fromRow()` is Nextcloud's own
	 *              row constructor, not a collaborator that could be injected.
	 */
	public function hydrate(array $source, array $row): ?ObjectEntity {
		try {
			if ($source['legacy'] === true) {
				return ObjectEntity::fromRow($row);
			}

			return $this->objectReader->findUnscoped(
				identifier: $row[$source['idColumn']],
				table: new RegisterSchema(register: $source['register'], schema: $source['schema'])
			);
		} catch (Exception $e) {
			return null;
		}
	}//end hydrate()

}//end class
