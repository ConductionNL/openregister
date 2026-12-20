<?php

/**
 * OpenRegister DeferredEntryStub
 *
 * Recognises the short reference a deferred listener entry travels as when
 * DeferredEntryStore kept the entry itself aside (openregister#4707). A job
 * asks this before it has a store at hand, so the check needs none.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Deferral;

/**
 * Tells a stub for an entry stored aside from a full entry.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-a-deferred-listener-chunk-fits-the-job-argument-limit
 */
final class DeferredEntryStub {

	/**
	 * Whether an entry is a stub for an entry stored aside.
	 *
	 * @param array<string, mixed> $entry The entry as the job received it.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-a-deferred-listener-chunk-fits-the-job-argument-limit
	 */
	public function isStub(array $entry): bool {
		return is_string($entry[DeferredEntryStore::ASIDE_KEY] ?? null) === true;
	}//end isStub()
}//end class
