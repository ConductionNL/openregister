<?php

/**
 * Core port: deferring listener work to chunked background jobs.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Service\Deferral\DeferralOptions;
use OCA\OpenRegister\Service\Deferral\DeferredEntry;

/**
 * What a listener outside Core uses of the deferral buffer (core.md section 3.2).
 *
 * Implemented by Service/Deferral/ListenerDeferralService, bound as the same
 * shared instance as Service/Deferral/ListenerDeferralInterface (which extends
 * this port), so every listener's buffers still coalesce.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface ListenerDeferralInterface {

	/**
	 * Default maximum entries per enqueued job.
	 *
	 * @var int
	 */
	public const DEFAULT_CHUNK_SIZE = 100;

	/**
	 * Whether deferral is enabled on this instance.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function isDeferralEnabled(): bool;

	/**
	 * Buffer one entry for its job class, flushing full chunks immediately; fail-soft.
	 *
	 * @param DeferredEntry   $deferred The entry and the job class it is enqueued for.
	 * @param DeferralOptions $options  Chunk size and optional coalescing key.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function deferEntry(DeferredEntry $deferred, DeferralOptions $options=new DeferralOptions()): void;

	/**
	 * Flush every remaining buffer to the job list now, instead of at request shutdown.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function flushAll(): void;
}//end interface
