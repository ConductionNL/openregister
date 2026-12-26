<?php

/**
 * OpenRegister Cascade Saves
 *
 * The save-handler side of a cascade: creates one nested object and reads the
 * URL generator the save handler hands the schema.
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
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/linked-entity-types/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSaveGuards;
use ReflectionClass;

/**
 * Saves the nested objects of a cascade through the save handler.
 *
 * @spec openspec/specs/linked-entity-types/spec.md
 */
final class CascadeSaves {

	/**
	 * Constructor.
	 *
	 * @param SaveObjectWriterInterface $saveHandler Handler for saving objects.
	 */
	public function __construct(
		private readonly SaveObjectWriterInterface $saveHandler,
	) {
	}//end __construct()

	/**
	 * Create one nested object in a schema; a new uuid is generated, and default RBAC and multitenancy apply.
	 *
	 * @param array    $data     The nested object, without identity.
	 * @param int|null $register The register of the cascade target.
	 * @param Schema   $schema   The schema the object is created in.
	 *
	 * @return ObjectEntity The created object.
	 */
	public function create(array $data, ?int $register, Schema $schema): ObjectEntity {
		return $this->saveHandler->saveObject(
			data: $data,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema)),
			guards: new ObjectSaveGuards(rbac: true, multitenancy: true)
		);
	}//end create()

	/**
	 * The URL generator the schema object needs, read from the save handler.
	 *
	 * @return mixed The save handler's URL generator.
	 */
	public function urlGenerator(): mixed {
		return (new ReflectionClass($this->saveHandler))->getProperty('urlGenerator')->getValue($this->saveHandler);
	}//end urlGenerator()
}//end class
