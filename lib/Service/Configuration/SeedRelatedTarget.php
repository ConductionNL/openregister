<?php

/**
 * The freshly seeded object a set of related items belongs to.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Configuration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Configuration;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft;
use OCA\OpenRegister\Service\File\FileTarget;

/**
 * A seeded object, where it lives, and the `_relatedItems` to create for it.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class SeedRelatedTarget
{

	/**
	 * @var array<string, mixed> The `_relatedItems` payload: files, notes, tasks.
	 */
	public array $items = [];

	/**
	 * @var int The register the object lives in.
	 */
	public int $registerId = 0;

	/**
	 * @var int The schema of the object.
	 */
	public int $schemaId = 0;

	/**
	 * @var string The title used in task subjects.
	 */
	public string $title = '';

	/**
	 * @var bool Whether a user is logged in, which notes and tasks need.
	 */
	public bool $hasUserContext = false;

	/**
	 * Name the seeded object.
	 *
	 * @param ObjectEntity $object The freshly seeded object.
	 */
	public function __construct(public readonly ObjectEntity $object)
	{
	}//end __construct()

	/**
	 * Where a seeded file is attached: the seeded object.
	 *
	 * @return FileTarget
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function fileTarget(): FileTarget
	{
		return new FileTarget(object: $this->object);
	}//end fileTarget()

	/**
	 * A seeded note on the seeded object.
	 *
	 * @param string $message The note text.
	 *
	 * @return NoteDraft
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function noteDraft(string $message): NoteDraft
	{
		return new NoteDraft(objectUuid: (string) $this->object->getUuid(), message: $message);
	}//end noteDraft()

	/**
	 * The register, schema and uuid a seeded task is linked to.
	 *
	 * @return ObjectRef
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function objectRef(): ObjectRef
	{
		return new ObjectRef(register: $this->registerId, schema: $this->schemaId, id: (string) $this->object->getUuid());
	}//end objectRef()
}//end class
