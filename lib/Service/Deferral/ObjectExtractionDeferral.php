<?php

/**
 * ObjectExtractionDeferral: object text extraction deferred in chunk jobs.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Deferral
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-object-text-extraction-in-background-mode-is-deferred-in-chunks
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Deferral;

use OCA\OpenRegister\BackgroundJob\JobHandles;
use OCA\OpenRegister\Kernel\Contracts\ObjectExtractionDeferralInterface;
use OCP\IAppConfig;

/**
 * Hands object ids to the shared listener deferral buffer for ObjectTextExtractionChunkJob.
 *
 * The entry is the object id only, so a chunk of 100 stays under the job
 * argument limit of Nextcloud 32 and 33; the id is also the dedupe key, so an
 * object saved twice before its chunk is flushed is queued once.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-object-text-extraction-in-background-mode-is-deferred-in-chunks
 */
final class ObjectExtractionDeferral implements ObjectExtractionDeferralInterface {

	/**
	 * Constructor.
	 *
	 * @param ListenerDeferralInterface $deferral  The shared deferral buffer.
	 * @param IAppConfig                $appConfig App config holding the chunk size.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ListenerDeferralInterface $deferral,
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * Whether extraction is deferred in chunks (false under `listenerDeferral=inline`).
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-object-text-extraction-in-background-mode-is-deferred-in-chunks
	 */
	#[\Override]
	public function isDeferralEnabled(): bool {
		return $this->deferral->isDeferralEnabled();
	}//end isDeferralEnabled()

	/**
	 * Buffer one object for a chunk extraction job, coalesced on its uuid when known, else its id.
	 *
	 * @param int    $objectId   The object id.
	 * @param string $objectUuid The object uuid; empty when unknown.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-object-text-extraction-in-background-mode-is-deferred-in-chunks
	 */
	#[\Override]
	public function deferObjectExtraction(int $objectId, string $objectUuid = ''): void {
		$entry     = ['id' => $objectId];
		$dedupeKey = (string)$objectId;
		if ($objectUuid !== '') {
			$entry['uuid'] = $objectUuid;
			$dedupeKey     = $objectUuid;
		}

		$this->deferral->defer(
			jobClass: JobHandles::OBJECT_TEXT_EXTRACTION_CHUNK,
			entry: $entry,
			chunkSize: $this->chunkSize(),
			dedupeKey: $dedupeKey
		);
	}//end deferObjectExtraction()

	/**
	 * The maximum number of objects per deferred extraction job: the app config
	 * `textExtractionChunkSize`, the default when it is unset, unreadable or below 1.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-object-text-extraction-in-background-mode-is-deferred-in-chunks
	 */
	private function chunkSize(): int {
		try {
			$size = $this->appConfig->getValueInt('openregister', self::CHUNK_SIZE_KEY, self::DEFAULT_CHUNK_SIZE);
		} catch (\Exception $e) {
			// A type conflict (the key stored as another type) is an Exception.
			return self::DEFAULT_CHUNK_SIZE;
		}

		if ($size < 1) {
			return self::DEFAULT_CHUNK_SIZE;
		}

		return $size;
	}//end chunkSize()
}//end class
