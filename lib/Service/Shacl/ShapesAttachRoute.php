<?php

/**
 * ShapesAttachRoute: attach a document now, or queue it when it is large.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Shacl
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Shacl;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\Schema\ShaclConfigurationException;

/**
 * Parsing the whole 7 MB GGM shapes file takes about 15 seconds and 160 MB
 * (measured 27 Dec 2026), too long for a request. A document of up to 1 MiB is
 * attached in the request; a larger one is queued (design 7).
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */
class ShapesAttachRoute
{

	/**
	 * Documents above this size are attached in the background: 1 MiB.
	 */
	public const INLINE_LIMIT_BYTES = 1048576;

	/**
	 * Constructor.
	 *
	 * @param ShapeAttachment  $attachment Slices and stores the document.
	 * @param ShaclAttachQueue $queue      Queues a large document.
	 */
	public function __construct(
		private readonly ShapeAttachment $attachment,
		private readonly ShaclAttachQueue $queue,
	) {
	}//end __construct()

	/**
	 * Attach a fetched document now, or queue it.
	 *
	 * @param Schema         $schema   The schema.
	 * @param ShapesDocument $document The fetched document.
	 *
	 * @return array{queued: bool, schema: Schema} Whether it was queued, and the schema (updated when it was not).
	 *
	 * @throws ShaclConfigurationException A refusal of the document.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function attach(Schema $schema, ShapesDocument $document): array {
		if (strlen($document->body) > self::INLINE_LIMIT_BYTES) {
			$this->queue->queue(schema: $schema, document: $document);
			return ['queued' => true, 'schema' => $schema];
		}

		return ['queued' => false, 'schema' => $this->attachNow(schema: $schema, document: $document)];
	}//end attach()

	/**
	 * Attach a fetched document now, whatever its size: the background job's own attach.
	 *
	 * @param Schema         $schema   The schema.
	 * @param ShapesDocument $document The fetched document.
	 *
	 * @return Schema The updated schema.
	 *
	 * @throws ShaclConfigurationException A refusal of the document.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function attachNow(Schema $schema, ShapesDocument $document): Schema {
		return $this->attachment->attach(schema: $schema, document: $document);
	}//end attachNow()
}//end class
