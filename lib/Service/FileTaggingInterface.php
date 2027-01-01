<?php

/**
 * FileTaggingInterface: the tags on the files of an object.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * Attach tags to a file and build the tag that marks an object's files.
 */
interface FileTaggingInterface {

	/**
	 * Attach tags to a file.
	 *
	 * Delegates to TaggingHandler for single-responsibility tag attachment.
	 *
	 * @param string $fileId The file ID.
	 * @param array $tags Tags to associate with the file.
	 *
	 * @return void
	 *
	 * @phpstan-param array<int, string> $tags
	 * @psalm-param   array<int, string> $tags
	 *
	 * @spec openspec/specs/file-actions/spec.md#file-creation-and-upsert-run-a-fixed-validate-write-own-tag-pipeline
	 *   (the `object:<uuid>` + caller-tag attachment step of the create/upsert pipeline)
	 */
	public function attachTagsToFile(string $fileId, array $tags = []): void;

	/**
	 * Generate the object tag for a given ObjectEntity.
	 *
	 * Delegates to TaggingHandler for single-responsibility tag generation.
	 *
	 * @param ObjectEntity|string $objectEntity The object entity to generate the tag for.
	 *
	 * @return string The object tag (e.g., 'object:uuid').
	 *
	 * @psalm-return   string
	 * @phpstan-return string
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function generateObjectTag(ObjectEntity|string $objectEntity): string;
}//end interface
