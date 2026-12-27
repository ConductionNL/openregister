<?php

/**
 * OpenRegister OfficeFileAddress
 *
 * Where one file of an object sits, as the Office page route names it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File;

/**
 * The register, schema, object and file that the Office page of one file is addressed by.
 *
 * @psalm-immutable
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final class OfficeFileAddress {
	/**
	 * Constructor.
	 *
	 * @param string $register The register, as the route names it.
	 * @param string $schema   The schema, as the route names it.
	 * @param string $objectId The object's id.
	 * @param int    $fileId   The file's id.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function __construct(
		public readonly string $register,
		public readonly string $schema,
		public readonly string $objectId,
		public readonly int $fileId,
	) {
	}//end __construct()

	/**
	 * The parameters of the Office page route.
	 *
	 * @return array{register: string, schema: string, id: string, fileId: int}
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function routeParameters(): array {
		return ['register' => $this->register, 'schema' => $this->schema, 'id' => $this->objectId, 'fileId' => $this->fileId];
	}//end routeParameters()
}//end class
