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
use OCA\OpenRegister\Service\SystemOperationContext;
use OCA\OpenRegister\Service\Deferral\DeferredListenerContext;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;

/**
 * Deferred object text extraction for a chunk of objects, under the forwarded actor.
 *
 * ObjectChangeListener hands the id of every object created or updated in
 * background extraction mode to the deferral buffer, which queues one of these
 * jobs per chunk instead of one ObjectTextExtractionJob per object
 * (openregister#4241). Each entry is `['id' => <object id>, 'uuid' => <object uuid>]`;
 * the uuid names one object across all magic tables, so it is used when
 * present. An entry queued before it was carried has only the id, which is
 * read as before (openregister#17397).
 *
 * Extraction is indexing, not a read on somebody's behalf: one chunk can hold
 * objects written by several flows of one cron process, each under its own
 * `runAs` identity, while the chunk carries only the first actor the process
 * captured. So the objects are read with no session user inside the
 * system-operation scope, and every object of the chunk is extracted whoever
 * wrote it (openregister#17389). Who may see an object is decided when search
 * results are read, not here.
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
		private readonly ActorForwardingServices $actor,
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

		$extracted = $this->asIndexer(work: fn (): int => $this->extractAll(entries: $entries));

		$this->logger->info(
			message: '[ObjectTextExtractionChunkJob] Chunk processed',
			context: ['file' => __FILE__, 'line' => __LINE__, 'entries' => count($entries), 'extracted' => $extracted]
		);
	}//end runDeferred()

	/**
	 * Run the work with no session user, inside the system-operation scope, then restore the user.
	 *
	 * The actor-forwarded base class has set the session to the chunk's captured
	 * actor. A trusted system read needs no user at all, so the user is cleared
	 * for the work and put back in a `finally`, also on an exception.
	 *
	 * @param callable(): int $work The extraction of the chunk.
	 *
	 * @return int What the work returned.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-object-text-extraction-in-background-mode-is-deferred-in-chunks
	 */
	private function asIndexer(callable $work): int {
		$session  = $this->actor->userSession;
		$previous = $session->getUser();
		$session->setUser(null);

		try {
			// NOSEMGREP: php.lang.security.exec-use.exec-use -- SystemOperationContext is a scope flag, no process is started.
			return (new SystemOperationContext())->run($work);
		} finally {
			$session->setUser($previous);
		}
	}//end asIndexer()

	/**
	 * Extract every object of the chunk, one by one.
	 *
	 * @param array<int, array<string, mixed>> $entries The chunk's entries.
	 *
	 * @return int How many objects were extracted without an exception.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-object-text-extraction-in-background-mode-is-deferred-in-chunks
	 */
	private function extractAll(array $entries): int {
		$extracted = 0;
		foreach ($entries as $entry) {
			if ($this->extractOne(entry: $entry) === true) {
				$extracted++;
			}
		}

		return $extracted;
	}//end extractAll()

	/**
	 * Extract one object, by uuid when the entry carries one; a failure is logged and reported as false.
	 *
	 * @param array<string, mixed> $entry The chunk entry.
	 *
	 * @return bool Whether the extraction ran without an exception; false for an entry with neither.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-object-text-extraction-in-background-mode-is-deferred-in-chunks
	 */
	private function extractOne(array $entry): bool {
		$identifier = self::identifierOf(entry: $entry);
		if ($identifier === null) {
			return false;
		}

		try {
			$this->textExtractor->extractObject(objectId: $identifier, forceReExtract: false);
			return true;
		} catch (\Throwable $e) {
			$this->logFailure(entry: $entry, error: $e);
			return false;
		}
	}//end extractOne()

	/**
	 * Log that one object of the chunk failed, with its id and uuid.
	 *
	 * @param array<string, mixed> $entry The chunk entry.
	 * @param \Throwable           $error What went wrong.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-object-text-extraction-in-background-mode-is-deferred-in-chunks
	 */
	private function logFailure(array $entry, \Throwable $error): void {
		$this->logger->error(
			message: '[ObjectTextExtractionChunkJob] Text extraction failed for one object of the chunk',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'object_id' => (int)($entry['id'] ?? 0),
				'object_uuid' => ($entry['uuid'] ?? ''),
				'error' => $error->getMessage(),
			]
		);
	}//end logFailure()

	/**
	 * What an entry names its object by: the uuid when it has one, else a positive numeric id, else nothing.
	 *
	 * @param array<string, mixed> $entry The chunk entry.
	 *
	 * @return int|string|null The uuid or the id; null for an entry with neither.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-object-text-extraction-in-background-mode-is-deferred-in-chunks
	 */
	private static function identifierOf(array $entry): int|string|null {
		$objectUuid = (string)($entry['uuid'] ?? '');
		if ($objectUuid !== '') {
			return $objectUuid;
		}

		$objectId = (int)($entry['id'] ?? 0);
		if ($objectId > 0) {
			return $objectId;
		}

		return null;
	}//end identifierOf()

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
