<?php

/**
 * ObjectFileAccessInterface: the file gate on an object, as OpenRegister's own callers use it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\ObjectFileAccessDeniedException;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFileRightsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;

/**
 * The Core file-rights contract, widened with what the files controllers and guards ask: the object a route
 * names when it may be read or changed, the update verdict, and the file-verb vocabulary.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
interface ObjectFileAccessInterface extends ObjectFileRightsInterface {

	/**
	 * The file verbs; a block naming any of them opts its schema in.
	 *
	 * @var array<int, string>
	 */
	public const FILE_VERBS = [self::READ_FILES, self::ADD_FILES, self::DELETE_FILES];

	/**
	 * The matrix key that declares whether a schema is in the file-verb regime
	 * through its matrix. A `rowsFrom` matrix is in it unless this is false,
	 * so a provider that fails cannot take the regime away with its rows.
	 *
	 * @var string
	 */
	public const MATRIX_FILE_VERBS = 'fileVerbs';

	/**
	 * The object an ObjectRef names, when the caller may read it.
	 *
	 * @param ObjectRef $ref The register, schema and object references from the route.
	 *
	 * @return ObjectEntity The readable object.
	 *
	 * @throws ObjectFileAccessDeniedException With 404 when the caller may not read it.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function readable(ObjectRef $ref): ObjectEntity;

	/**
	 * The object an ObjectRef names, when the caller may change it.
	 *
	 * @param ObjectRef $ref  The register, schema and object references from the route.
	 * @param string    $verb The file verb the change needs when the schema names file verbs: addFiles or deleteFiles.
	 *
	 * @return ObjectEntity The changeable object.
	 *
	 * @throws ObjectFileAccessDeniedException With 404 when the caller may not read it, 403 when it may read but not update it.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function changeable(ObjectRef $ref, string $verb = self::ADD_FILES): ObjectEntity;

	/**
	 * Whether the caller may update an object.
	 *
	 * @param ObjectEntity $object The object, already known to be readable.
	 *
	 * @return bool True when the update rule lets the caller change it.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function mayUpdate(ObjectEntity $object): bool;
}//end interface
