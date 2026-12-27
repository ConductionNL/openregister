<?php

/**
 * ObjectTextExtractionChunkJob: deferred object text extraction for a chunk of objects.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @psalm-suppress UnusedClass
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob;

use OCA\OpenRegister\BackgroundJob\Support\ActorForwardingServices;
use OCA\OpenRegister\Kernel\Contracts\TextExtractionServiceInterface;
use OCA\OpenRegister\Service\Deferral\DeferredListenerContext;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;

/**
 * Deferred object text extraction for a chunk of objects, under the forwarded actor.
 *
 * ObjectChangeListener hands the id of every object created or updated in
 * background extraction mode to the deferral buffer, which queues one of these
 * jobs per chunk instead of one ObjectTextExtractionJob per object
 * (openregister#4241). Each entry is `['id' => <object id>]`.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-object-text-extraction-in-background-mode-is-deferred-in-chunks
 */
class ObjectTextExtractionChunkJob extends ActorForwardedJob {
	/**
	 * Wire the extraction collaborators on top of the actor plumbing.
	 *
	 * @param ITimeFactory                   $time          Time factory for the parent job class.
	 * @param ActorForwardingServices        $actor         The identity plumbing the parent job runs the work as.
	 * @param IAppConfig                     $config        App config holding objectManagement.objectExtractionMode.
	 * @param TextExtractionServiceInterface $textExtractor Extracts the text of one object.
	 *
	 * @return void
	 */
	public function __construct(
		ITimeFactory $time,
		ActorForwardingServices $actor,
		private readonly IAppConfig $config,
		private readonly TextExtractionServiceInterface $textExtractor,
	) {
		parent::__construct(
			time: $time,
			userSession: $actor->userSession,
			userManager: $actor->userManager,
			organisation: $actor->organisation,
			logger: $actor->logger,
			entryStore: $actor->entryStore
		);
	}//end __construct()

	/**
	 * Extract the text of every object in the chunk, one by one.
	 *
	 * Object extraction switched off (`objectExtractionMode` `none`) makes the
	 * whole chunk a no-op, as it does for ObjectTextExtractionJob. A failure
	 * on one object is logged and does not stop the rest of the chunk.
	 *
	 * @param DeferredListenerContext $context The captured dispatch-time context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-object-text-extraction-in-background-mode-is-deferred-in-chunks
	 */
	#[\Override]
	protected function runDeferred(DeferredListenerContext $context): void {
		$entries = $context->getEntries();
		if ($this->isEnabled() === false) {
			$this->logger->info(
				message: '[ObjectTextExtractionChunkJob] Object extraction is disabled. Not extracting text from objects.',
				context: ['file' => __FILE__, 'line' => __LINE__, 'entries' => count($entries)]
			);
			return;
		}

		$extracted = $this->extractAll(entries: $entries);
		$this->logger->info(
			message: '[ObjectTextExtractionChunkJob] Chunk processed',
			context: ['file' => __FILE__, 'line' => __LINE__, 'entries' => count($entries), 'extracted' => $extracted]
		);
	}//end runDeferred()

	/**
	 * Extract the text of every entry's object.
	 *
	 * @param array<int, array<string, mixed>> $entries The chunk's entries, each with the object id.
	 *
	 * @return int How many objects had their text extracted.
	 */
	private function extractAll(array $entries): int {
		$extracted = 0;
		foreach ($entries as $entry) {
			$objectId = (int)($entry['id'] ?? 0);
			if ($objectId > 0 && $this->extractOne(objectId: $objectId) === true) {
				$extracted++;
			}
		}

		return $extracted;
	}//end extractAll()

	/**
	 * Extract one object; a failure is logged and reported as false.
	 *
	 * @param int $objectId The object id.
	 *
	 * @return bool Whether the extraction ran without an exception.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-object-text-extraction-in-background-mode-is-deferred-in-chunks
	 */
	private function extractOne(int $objectId): bool {
		try {
			$this->textExtractor->extractObject(objectId: $objectId, forceReExtract: false);
			return true;
		} catch (\Throwable $e) {
			$this->logger->error(
				message: '[ObjectTextExtractionChunkJob] Text extraction failed for one object of the chunk',
				context: ['file' => __FILE__, 'line' => __LINE__, 'object_id' => $objectId, 'error' => $e->getMessage()]
			);
			return false;
		}
	}//end extractOne()

	/**
	 * Whether object text extraction is switched on in the objectManagement setting.
	 *
	 * The same reading as ObjectTextExtractionJob::isEnabled().
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-object-text-extraction-in-background-mode-is-deferred-in-chunks
	 */
	private function isEnabled(): bool {
		$value = $this->config->getValueString(app: 'openregister', key: 'objectManagement', default: '{}');
		$objectSettings = json_decode($value, true);
		if (is_array($objectSettings) === false) {
			return true;
		}

		return ($objectSettings['objectExtractionMode'] ?? 'background') !== 'none';
	}//end isEnabled()
}//end class
