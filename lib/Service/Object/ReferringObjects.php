<?php
/**
 * ReferringObjects: the objects of one schema that refer to given uuids.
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

use OCA\OpenRegister\Db\MagicMapper\MagicRelationReaderInterface;
use OCA\OpenRegister\Db\MagicMapper\RelationBatchLookup;
use OCA\OpenRegister\Kernel\Contracts\ReferringObjectsInterface;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;

/**
 * Reads the referring objects through the magic tables' relations index.
 *
 * @spec openspec/specs/notificatie-engine/spec.md#scenario-organisations-using-an-application-hear-about-a-new-version
 */
class ReferringObjects implements ReferringObjectsInterface {

	/**
	 * Constructor.
	 *
	 * @param MagicRelationReaderInterface $relations Reads the referring objects.
	 */
	public function __construct(
		private readonly MagicRelationReaderInterface $relations,
	) {
	}//end __construct()

	/**
	 * The objects in the schema that refer to any of the uuids.
	 *
	 * @param array<int, string> $uuids      The referred uuids.
	 * @param int                $schemaId   The schema.
	 * @param int                $registerId The register.
	 * @param string             $fieldName  The referring property.
	 *
	 * @return list<\OCA\OpenRegister\Db\ObjectEntity>
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#scenario-organisations-using-an-application-hear-about-a-new-version
	 */
	#[\Override]
	public function referringTo(array $uuids, int $schemaId, int $registerId, string $fieldName): array {
		return $this->relations->findByRelationBatchIn(
			ref: new RegisterSchemaRef(register: $registerId, schema: $schemaId),
			lookup: new RelationBatchLookup(uuids: $uuids, fieldName: $fieldName)
		);
	}//end referringTo()
}//end class
