<?php

/**
 * OpenRegister RelationAddressRewrite
 *
 * A relation row stores the register and schema of both of its ends, because
 * that is what the deep link and the graph node are built from. Those two ids
 * are the one part of an object's address a move changes; the uuid stays. A
 * row left naming the old address opens the object where it no longer lives,
 * so a move rewrites them eagerly (design D-3).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/objects-crud/spec.md#requirement-the-old-address-keeps-answering
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\ObjectRelation;
use OCA\OpenRegister\Db\ObjectRelationMapperInterface;

/**
 * Rewrites the stored addresses of an object's relation rows after a move.
 *
 * @spec openspec/specs/objects-crud/spec.md#requirement-the-old-address-keeps-answering
 */
final class RelationAddressRewrite implements RelationAddressRewriteInterface {

	/**
	 * Constructor.
	 *
	 * @param ObjectRelationMapperInterface $relations The relation rows.
	 */
	public function __construct(
		private readonly ObjectRelationMapperInterface $relations,
	) {
	}//end __construct()

	/**
	 * Rewrite the register and schema every relation row stores for an object.
	 *
	 * @param string $uuid     The object's uuid.
	 * @param int    $register The register it now lives in.
	 * @param int    $schema   The schema it now lives in.
	 *
	 * @return int The number of rows rewritten.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-the-old-address-keeps-answering
	 */
	#[\Override]
	public function rewrite(string $uuid, int $register, int $schema): int {
		if ($uuid === '') {
			return 0;
		}

		$moved     = new MovedObject(uuid: $uuid, to: new ObjectAddress(register: $register, schema: $schema));
		$rewritten = 0;
		foreach ($this->relations->findTouching(uuids: [$uuid]) as $row) {
			if ($this->readdress(row: $row, moved: $moved) === true) {
				$this->relations->save(relation: $row);
				$rewritten++;
			}
		}

		return $rewritten;
	}//end rewrite()

	/**
	 * Point whichever end of a row is the moved object at its new address.
	 *
	 * A row from the object to itself has both ends rewritten.
	 *
	 * @param ObjectRelation $row   The row.
	 * @param MovedObject    $moved The moved object and its new address.
	 *
	 * @return bool Whether the row changed.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-the-old-address-keeps-answering
	 */
	private function readdress(ObjectRelation $row, MovedObject $moved): bool {
		$source = $this->readdressSource(row: $row, moved: $moved);
		$target = $this->readdressTarget(row: $row, moved: $moved);

		return ($source === true || $target === true);
	}//end readdress()

	/**
	 * Point the source end of a row at the moved object's new address, when it is the moved object.
	 *
	 * @param ObjectRelation $row   The row.
	 * @param MovedObject    $moved The moved object and its new address.
	 *
	 * @return bool Whether the row changed.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-the-old-address-keeps-answering
	 */
	private function readdressSource(ObjectRelation $row, MovedObject $moved): bool {
		$register = $moved->to->register;
		$schema   = $moved->to->schema;
		if ($row->getSourceUuid() !== $moved->uuid || ($row->getSourceRegister() === $register && $row->getSourceSchema() === $schema)) {
			return false;
		}

		$row->setSourceRegister($register);
		$row->setSourceSchema($schema);

		return true;
	}//end readdressSource()

	/**
	 * Point the target end of a row at the moved object's new address, when it is the moved object.
	 *
	 * @param ObjectRelation $row   The row.
	 * @param MovedObject    $moved The moved object and its new address.
	 *
	 * @return bool Whether the row changed.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-the-old-address-keeps-answering
	 */
	private function readdressTarget(ObjectRelation $row, MovedObject $moved): bool {
		$register = $moved->to->register;
		$schema   = $moved->to->schema;
		if ($row->getTargetUuid() !== $moved->uuid || ($row->getTargetRegister() === $register && $row->getTargetSchema() === $schema)) {
			return false;
		}

		$row->setTargetRegister($register);
		$row->setTargetSchema($schema);

		return true;
	}//end readdressTarget()
}//end class
