<?php

/**
 * Core port: running a queued job's deferred entries as the captured actor.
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

/**
 * What a queued job outside Core uses of BackgroundJob/ActorForwardedJob.
 *
 * Implemented by BackgroundJob/ForwardedJobRunner, which is an
 * ActorForwardedJob: it restores entries stored aside, impersonates the
 * captured user (or skips when that user no longer resolves), runs under the
 * captured write cause, and always restores the previous session user.
 */
interface ActorForwardedRunInterface {
	/**
	 * Run one job argument's deferred entries as the actor captured with them.
	 *
	 * Nothing runs when the argument carries no entries, or when its captured
	 * user no longer resolves.
	 *
	 * @param mixed                                       $argument The queued job's argument, as ListenerDeferralService wrote it.
	 * @param string                                      $job      The job class, named in the log lines.
	 * @param callable(list<array<string, mixed>>): void $work     The job's work, given the restored entries.
	 *
	 * @return void
	 */
	public function runForwarded(mixed $argument, string $job, callable $work): void;
}//end interface
