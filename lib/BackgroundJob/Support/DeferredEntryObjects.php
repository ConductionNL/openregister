<?php

/**
 * OpenRegister DeferredEntryObjects
 *
 * Runs a deferred job's entries under the forwarded actor and hands each one its current object.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob\Support;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ActorForwardedRunInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\DeferredEntryObjectResolverInterface;

/**
 * The entries of a deferred job, each with the object it is about as it is now.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
final class DeferredEntryObjects {

	/**
	 * Constructor.
	 *
	 * @param ActorForwardedRunInterface           $forwarded Runs the work as the actor who queued it.
	 * @param DeferredEntryObjectResolverInterface $resolver  The entry's object as it is now.
	 */
	public function __construct(
		private readonly ActorForwardedRunInterface $forwarded,
		private readonly DeferredEntryObjectResolverInterface $resolver,
	) {
	}//end __construct()

	/**
	 * Run the work once per entry whose object still exists, as the actor who queued the job.
	 *
	 * @param mixed                                              $argument The queued job's argument.
	 * @param string                                             $job      The job class, named in the log lines.
	 * @param callable(array<string, mixed>, ObjectEntity): void $work     The work for one entry and its object.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function each(mixed $argument, string $job, callable $work): void {
		$this->forwarded->runForwarded(
			argument: $argument,
			job: $job,
			work: function (array $entries) use ($work): void {
				foreach ($entries as $entry) {
					$object = $this->resolver->resolve(entry: $entry);
					if ($object !== null) {
						$work($entry, $object);
					}
				}
			}
		);
	}//end each()
}//end class
