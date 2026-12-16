<?php

/**
 * OpenRegister image redaction stores
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/image-anonymisation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use OCA\OpenRegister\Db\GdprEntityMapperInterface;
use OCA\OpenRegister\Files\Db\AnonymisationLogMapper;
use OCA\OpenRegister\Files\Db\ChunkSourceReaderInterface;
use OCA\OpenRegister\Files\Db\EntityRelationMapperInterface;

/**
 * Where the image redaction service reads OCR words and stores regions, entities and runs.
 *
 * @spec openspec/specs/image-anonymisation/spec.md
 */
final class ImageRedactionStores {
	/**
	 * Bundle the services.
	 *
	 * @param ChunkSourceReaderInterface    $chunks    The file's chunks, where the OCR words are kept.
	 * @param EntityRelationMapperInterface $relations The entity relations.
	 * @param GdprEntityMapperInterface     $entities  The entities.
	 * @param AnonymisationLogMapper|null   $runs      Where detection runs are recorded; none records nothing.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md
	 */
	public function __construct(
		public readonly ChunkSourceReaderInterface $chunks,
		public readonly EntityRelationMapperInterface $relations,
		public readonly GdprEntityMapperInterface $entities,
		public readonly ?AnonymisationLogMapper $runs = null,
	) {
	}//end __construct()
}//end class
