<?php

/**
 * ShapesAttachRequest: attach shapes by URL now, or in the background when large.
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

use OCA\OpenRegister\BackgroundJob\ShaclAttachJob;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\Schema\ShaclConfigurationException;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException;
use OCP\BackgroundJob\IJobList;

/**
 * The entry point of an attach by URL or provider: it fetches the document
 * once, attaches a document of up to 1 MiB in the request, and queues a
 * larger one as `ShaclAttachJob` with a "preparing" record (design 7). The
 * fetcher caches the document, so the job does not download it twice.
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */
class ShapesAttachRequest
{

	/**
	 * Documents above this size are attached in the background: 1 MiB.
	 */
	public const INLINE_LIMIT_BYTES = 1048576;

	/**
	 * Constructor.
	 *
	 * @param ShapesSource       $sources    Fetches the document.
	 * @param ShapeAttachment    $attachment Slices and stores it.
	 * @param ShaclAttachPending $pending    The "preparing" state.
	 * @param IJobList           $jobList    The background job list.
	 */
	public function __construct(
		private readonly ShapesSource $sources,
		private readonly ShapeAttachment $attachment,
		private readonly ShaclAttachPending $pending,
		private readonly IJobList $jobList,
	) {
	}//end __construct()

	/**
	 * Attach the shapes at a URL to a schema.
	 *
	 * @param Schema               $schema  The schema.
	 * @param string               $url     The document's URL.
	 * @param array<string, mixed> $options `provider`, `reference`, `userId` and `mode`, each optional.
	 *
	 * @return array{queued: bool, schema: Schema} Whether the attach was queued, and the schema (updated when it was not).
	 *
	 * @throws ShaclConfigurationException A refusal of the document.
	 * @throws SchemaFetchException unsafe_url, provider_unreachable or document_too_large.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function attachUrl(Schema $schema, string $url, array $options=[]): array {
		$document = $this->sources->fromUrl(
			url: $url,
			providerId: self::text(options: $options, key: 'provider'),
			reference: self::text(options: $options, key: 'reference')
		);

		if (strlen($document->body) > self::INLINE_LIMIT_BYTES) {
			$schemaId = (int) $schema->getId();
			$this->pending->preparing(schemaId: $schemaId, url: $url);
			$passed = array_intersect_key($options, array_flip(['provider', 'reference', 'userId', 'mode']));
			$this->jobList->add(ShaclAttachJob::class, ['schemaId' => $schemaId, 'url' => $url] + $passed);

			return ['queued' => true, 'schema' => $schema];
		}

		$updated = $this->attachment->attach(
			schema: $schema,
			document: $document,
			userId: self::text(options: $options, key: 'userId'),
			mode: self::text(options: $options, key: 'mode')
		);

		return ['queued' => false, 'schema' => $updated];
	}//end attachUrl()

	/**
	 * An optional string option.
	 *
	 * @param array<string, mixed> $options The options.
	 * @param string               $key     The key.
	 *
	 * @return string|null The value, or null.
	 */
	private static function text(array $options, string $key): ?string {
		$value = ($options[$key] ?? null);
		if (is_string($value) === false || $value === '') {
			return null;
		}

		return $value;
	}//end text()
}//end class
