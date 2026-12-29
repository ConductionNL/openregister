<?php

/**
 * OpenRegister Object Change Listener
 *
 * Listens for object creation and update events to queue asynchronous text extraction.
 * In background mode the objects are deferred in chunks (ObjectTextExtractionChunkJob),
 * never one job per object (openregister#4241).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\BackgroundJob\ProcessesJobHandlesInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Kernel\Contracts\AppSettingsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectExtractionDeferralInterface;
use OCA\OpenRegister\Kernel\Contracts\TextExtractionServiceInterface;
use OCP\BackgroundJob\IJobList;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;

/**
 * ObjectChangeListener
 *
 * Listens for object creation and update events to queue asynchronous text extraction.
 * Instead of processing objects synchronously (which would block user requests),
 * this listener hands each object to ObjectExtractionDeferralInterface, which collects
 * the objects of one process (single saves, a flow writing item by item, a bulk
 * save with events) and queues one ObjectTextExtractionChunkJob per chunk. The
 * chunk size is the app config `textExtractionChunkSize` (default 100). With the
 * deferral kill switch `listenerDeferral` set to `inline` the listener queues one
 * ObjectTextExtractionJob per object, as before.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 * @author   OpenRegister Team
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @template-implements IEventListener<ObjectCreatedEvent|ObjectUpdatedEvent>
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
class ObjectChangeListener implements IEventListener {

	/**
	 * Log messages of the extraction modes that leave the object to another trigger.
	 *
	 * @var array<string, string>
	 */
	private const SKIP_MESSAGES = [
		'cron'   => '[ObjectChangeListener] Cron mode - skipping, will be processed by scheduled job',
		'manual' => '[ObjectChangeListener] Manual mode - skipping, requires manual trigger',
	];

	/**
	 * Log messages of a failed extraction or queueing, by the mode that failed.
	 *
	 * @var array<string, string>
	 */
	private const FAILURE_MESSAGES = [
		'immediate'  => '[ObjectChangeListener] Immediate extraction failed',
		'background' => '[ObjectChangeListener] Failed to queue background job',
	];

	/**
	 * Constructor
	 *
	 * @param TextExtractionServiceInterface $textExtractSvc Text extraction service
	 * @param AppSettingsInterface $settingsService Settings service
	 * @param IJobList $jobList Job list for queuing background jobs
	 * @param LoggerInterface $logger Logger
	 * @param ObjectExtractionDeferralInterface $deferral Buffers object ids into chunk jobs
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function __construct(
		private readonly TextExtractionServiceInterface $textExtractSvc,
		private readonly AppSettingsInterface $settingsService,
		private readonly IJobList $jobList,
		private readonly LoggerInterface $logger,
		private readonly ObjectExtractionDeferralInterface $deferral,
	) {
	}//end __construct()

	/**
	 * Log that an object event reached the listener.
	 *
	 * @param Event        $event  The object event.
	 * @param ObjectEntity $object The created or updated object.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	private function logDetected(Event $event, ObjectEntity $object): void {
		$this->logger->debug(
			message: '[ObjectChangeListener] Object event detected',
			context: self::context(
				line: __LINE__,
				fields: ['event_type' => get_class($event), 'object_id' => $object->getId(), 'object_uuid' => $object->getUuid()]
			)
		);
	}//end logDetected()

	/**
	 * Handle object events
	 *
	 * @param Event $event Object event
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	#[\Override]
	public function handle(Event $event): void {
		// Only handle ObjectCreatedEvent and ObjectUpdatedEvent.
		if (($event instanceof ObjectCreatedEvent) === false && ($event instanceof ObjectUpdatedEvent) === false) {
			return;
		}

		$object = $event->getObject();
		$this->logDetected(event: $event, object: $object);

		try {
			$this->extract(object: $object);
		} catch (\Exception $e) {
			$this->logModeError(object: $object, error: $e);
		}
	}//end handle()

	/**
	 * Log that the extraction mode could not be determined or applied for an object.
	 *
	 * @param ObjectEntity $object The created or updated object.
	 * @param \Exception   $error  What went wrong.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	private function logModeError(ObjectEntity $object, \Exception $error): void {
		$this->logger->error(
			message: '[ObjectChangeListener] Error determining extraction mode',
			context: self::context(
				line: __LINE__,
				fields: ['object_id' => $object->getId(), 'error' => $error->getMessage(), 'trace' => $error->getTraceAsString()]
			)
		);
	}//end logModeError()

	/**
	 * Read the extraction mode and process the object accordingly.
	 *
	 * The settings are read first, so an object without an id (magic mapper
	 * objects use the UUID only) still costs one read before it is skipped.
	 *
	 * @param ObjectEntity $object The created or updated object.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	private function extract(ObjectEntity $object): void {
		$extractionMode = ($this->settingsService->getFileSettingsOnly()['extractionMode'] ?? 'background');
		$objectId = $object->getId();
		if ($objectId === null) {
			$this->logger->debug(
				message: '[ObjectChangeListener] Skipping extraction for object without ID (magic mapper?)',
				context: self::context(line: __LINE__, fields: [])
			);
			return;
		}

		$this->processExtractionMode(run: self::runFor(object: $object, mode: $extractionMode));
	}//end extract()

	/**
	 * The extraction run for a saved object in the configured mode.
	 *
	 * @param ObjectEntity $object The saved object, with an ID.
	 * @param string       $mode   The configured extraction mode.
	 *
	 * @return ObjectExtractionRun The run to process.
	 */
	private static function runFor(ObjectEntity $object, string $mode): ObjectExtractionRun {
		$run = new ObjectExtractionRun();
		$run->mode = $mode;
		// The caller has already skipped an object without an ID.
		$run->objectId = (int) $object->getId();
		$run->objectUuid = $object->getUuid();

		return $run;
	}//end runFor()

	/**
	 * Process extraction based on configured mode
	 *
	 * Cron and manual mode skip the object; an unknown mode falls back to background.
	 *
	 * @param ObjectExtractionRun $run The mode, object ID and object UUID.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	private function processExtractionMode(ObjectExtractionRun $run): void {
		if (isset(self::SKIP_MESSAGES[$run->mode]) === true) {
			$this->logger->debug(message: self::SKIP_MESSAGES[$run->mode], context: self::context(line: __LINE__, fields: ['object_id' => $run->objectId]));
			return;
		}

		if ($run->mode === 'immediate') {
			$this->processImmediateExtraction(run: $run);
			return;
		}

		if ($run->mode === 'background') {
			$this->processBackgroundExtraction(run: $run);
			return;
		}

		$this->processUnknownMode(run: $run);
	}//end processExtractionMode()

	/**
	 * Process immediate synchronous extraction
	 *
	 * @param ObjectExtractionRun $run The object ID to extract and its UUID for logging.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	private function processImmediateExtraction(ObjectExtractionRun $run): void {
		$this->logger->info(
			message: '[ObjectChangeListener] Immediate mode - processing synchronously',
			context: self::context(line: __LINE__, fields: ['object_id' => $run->objectId, 'object_uuid' => $run->objectUuid])
		);

		try {
			$this->textExtractSvc->extractObject(objectId: $run->objectId);
			$this->logger->info(
				message: '[ObjectChangeListener] Immediate extraction completed',
				context: self::context(line: __LINE__, fields: ['object_id' => $run->objectId])
			);
		} catch (\Exception $e) {
			$this->logFailure(run: $run, error: $e);
		}
	}//end processImmediateExtraction()

	/**
	 * Queue the object for background extraction.
	 *
	 * Deferral on (the default): the object id goes into the deferral buffer
	 * and reaches the job list in a chunk job of at most the configured chunk
	 * size. Kill switch `listenerDeferral=inline`: one ObjectTextExtractionJob
	 * for this object, the behaviour before chunking.
	 *
	 * @param ObjectExtractionRun $run The object ID to extract and its UUID for logging.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-object-text-extraction-in-background-mode-is-deferred-in-chunks
	 */
	private function processBackgroundExtraction(ObjectExtractionRun $run): void {
		$this->logger->info(
			message: '[ObjectChangeListener] Background mode - queueing extraction job',
			context: self::context(line: __LINE__, fields: ['object_id' => $run->objectId, 'object_uuid' => $run->objectUuid])
		);

		try {
			$this->enqueue(run: $run);
			$this->logger->debug(
				message: '[ObjectChangeListener] Background extraction job queued',
				context: self::context(line: __LINE__, fields: ['object_id' => $run->objectId])
			);
		} catch (\Exception $e) {
			$this->logFailure(run: $run, error: $e);
		}
	}//end processBackgroundExtraction()

	/**
	 * Log a failed extraction or queueing of one object, in the words of its mode.
	 *
	 * @param ObjectExtractionRun $run   The mode that failed and the object.
	 * @param \Exception          $error What went wrong.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	private function logFailure(ObjectExtractionRun $run, \Exception $error): void {
		$this->logger->error(
			message: self::FAILURE_MESSAGES[$run->mode],
			context: self::context(line: __LINE__, fields: ['object_id' => $run->objectId, 'error' => $error->getMessage()])
		);
	}//end logFailure()

	/**
	 * Handle unknown extraction mode (fallback to background)
	 *
	 * @param ObjectExtractionRun $run The unknown mode and the object ID.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	private function processUnknownMode(ObjectExtractionRun $run): void {
		$this->logger->warning(
			message: '[ObjectChangeListener] Unknown extraction mode, defaulting to background',
			context: self::context(line: __LINE__, fields: ['object_id' => $run->objectId, 'extraction_mode' => $run->mode])
		);

		$this->enqueue(run: $run);
	}//end processUnknownMode()

	/**
	 * Hand the object to the deferral buffer, or under the kill switch queue
	 * one ObjectTextExtractionJob for it.
	 *
	 * An object saved twice before its chunk is flushed is queued once. The
	 * chunk entry carries the object's uuid, which, unlike the numeric id, is
	 * unique across magic tables (openregister#17397).
	 *
	 * @param ObjectExtractionRun $run The object ID and UUID to extract.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-object-text-extraction-in-background-mode-is-deferred-in-chunks
	 */
	private function enqueue(ObjectExtractionRun $run): void {
		$objectId = $run->objectId;
		if ($this->deferral->isDeferralEnabled() === true) {
			$this->deferral->deferObjectExtraction(objectId: $objectId, objectUuid: $run->objectUuid);
			return;
		}

		$this->jobList->add(job: ProcessesJobHandlesInterface::OBJECT_TEXT_EXTRACTION, argument: ['object_id' => $objectId]);
	}//end enqueue()

	/**
	 * A log context: this file, the logging line, then the given fields.
	 *
	 * @param int                  $line   The line that logs.
	 * @param array<string, mixed> $fields The fields that follow.
	 *
	 * @return array<string, mixed> The context.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	private static function context(int $line, array $fields): array {
		return ['file' => __FILE__, 'line' => $line] + $fields;
	}//end context()
}//end class
