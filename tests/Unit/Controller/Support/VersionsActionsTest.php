<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\VersionsActions;
use OCA\OpenRegister\Controller\Support\VersionsControllerServices;
use OCA\OpenRegister\Controller\Support\VersionsDraftActions;
use OCA\OpenRegister\Controller\Support\VersionsPreview;
use OCA\OpenRegister\Service\Object\DraftPromoter;
use OCA\OpenRegister\Service\Object\DraftService;
use OCA\OpenRegister\Service\Sharing\AccessLinkServiceInterface;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;

/**
 * Pins the two halves of the versions controller: the draft actions and the
 * preview, both over the same services and the same request.
 */
final class VersionsActionsTest extends TestCase {

	public function testBothHalvesShareTheServicesAndTheRequest(): void {
		$request  = $this->createMock(IRequest::class);
		$services = new VersionsControllerServices(
			drafts: $this->createMock(DraftService::class),
			promoter: $this->createMock(DraftPromoter::class),
			links: $this->createMock(AccessLinkServiceInterface::class),
		);

		$actions = new VersionsActions(request: $request, services: $services);

		$this->assertInstanceOf(VersionsDraftActions::class, $actions->drafts);
		$this->assertInstanceOf(VersionsPreview::class, $actions->preview);
		$read = static fn (object $o, string $p): mixed => (new \ReflectionProperty($o, $p))->getValue($o);
		foreach ([$actions->drafts, $actions->preview] as $half) {
			$this->assertSame($services, $read($half, 'services'));
			$this->assertSame($request, $read($half, 'request'));
		}
	}
}
