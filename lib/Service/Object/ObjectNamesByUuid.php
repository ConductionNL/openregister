<?php
/**
 * ObjectNamesByUuid: the stored names of many objects, in one read across the magic tables.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\MagicMapper\MagicCrossTableReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectNamesByUuidInterface;

/**
 * Names objects by uuid with one findMultipleAcrossAllMagicTables read, soft-deleted objects excluded.
 *
 * @spec openspec/changes/archive/2026-12-11-audit-report-names-in-one-read/tasks.md
 */
final class ObjectNamesByUuid implements ObjectNamesByUuidInterface {

	/**
	 * Constructor.
	 *
	 * @param MagicCrossTableReaderInterface $tables Reads objects by uuid across the magic tables.
	 */
	public function __construct(
		private readonly MagicCrossTableReaderInterface $tables,
	) {
	}//end __construct()

	/**
	 * The name of every given object.
	 *
	 * @param list<string> $uuids The object uuids.
	 *
	 * @return array<string, string> Name by uuid, every given uuid present.
	 *
	 * @spec openspec/changes/archive/2026-12-11-audit-report-names-in-one-read/tasks.md
	 */
	#[\Override]
	public function namesByUuid(array $uuids): array {
		$names = array_fill_keys($uuids, '');
		if ($uuids === []) {
			return $names;
		}

		foreach ($this->tables->findMultipleAcrossAllMagicTables(uuids: $uuids, includeDeleted: false) as $object) {
			$uuid = (string)$object->getUuid();
			if (array_key_exists($uuid, $names) === true) {
				$names[$uuid] = (string)$object->getName();
			}
		}

		return $names;
	}//end namesByUuid()
}//end class
