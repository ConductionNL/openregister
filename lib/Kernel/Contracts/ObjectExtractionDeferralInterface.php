<?php

/**
 * ObjectExtractionDeferralInterface: defer an object's text extraction into a chunk job.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts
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

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * Defers the background text extraction of objects in chunks, not one job per object.
 *
 * The objects deferred in one process (single saves, a flow writing item by
 * item, a bulk save with events) reach the job list as one chunk job per at
 * most `textExtractionChunkSize` objects (openregister#4241). With the listener
 * deferral kill switch on, isDeferralEnabled() is false and the caller queues
 * its per-object job itself.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-object-text-extraction-in-background-mode-is-deferred-in-chunks
 */
interface ObjectExtractionDeferralInterface {

	/**
	 * App-config key of the maximum number of objects per deferred extraction job.
	 *
	 * @var string
	 */
	public const CHUNK_SIZE_KEY = 'textExtractionChunkSize';

	/**
	 * Default number of objects per deferred extraction job.
	 *
	 * @var integer
	 */
	public const DEFAULT_CHUNK_SIZE = 100;

	/**
	 * Whether extraction is deferred in chunks (false under `listenerDeferral=inline`).
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-object-text-extraction-in-background-mode-is-deferred-in-chunks
	 */
	public function isDeferralEnabled(): bool;

	/**
	 * Buffer one object for a chunk extraction job; an object already buffered is not added twice.
	 *
	 * With a uuid the entry carries it and it is the dedupe key, because a
	 * numeric id is only unique within one magic table. Without one, the
	 * numeric id is both, as before.
	 *
	 * @param int    $objectId   The object id.
	 * @param string $objectUuid The object uuid; empty when unknown.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-object-text-extraction-in-background-mode-is-deferred-in-chunks
	 */
	public function deferObjectExtraction(int $objectId, string $objectUuid = ''): void;
}//end interface
