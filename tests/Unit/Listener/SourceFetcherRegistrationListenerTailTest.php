<?php

/**
 * Tail test for SourceFetcherRegistrationListener: any other event is left alone.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Listener\SourceFetcherRegistrationListener;
use OCA\OpenRegister\Service\Sync\RestApiSourceFetcher;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SourceFetcherRegistrationListener::class)]
final class SourceFetcherRegistrationListenerTailTest extends TestCase {

	public function testAnyOtherEventIsLeftAlone(): void {
		$event = $this->createMock(Event::class);
		$event->expects($this->never())->method($this->anything());
		$fetcher = $this->createMock(RestApiSourceFetcher::class);
		$fetcher->expects($this->never())->method($this->anything());

		(new SourceFetcherRegistrationListener($fetcher))->handle($event);
	}
}
