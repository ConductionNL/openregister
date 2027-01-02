<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

use OCA\OpenRegister\Kernel\Contracts\Core\AppDeepLinksInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Notifications\Service\Notification\ActionLinkSources;
use OCA\OpenRegister\Notifications\Service\Notification\MessageRendering;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationTemplating;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Pins the deeplink sources of a notification action: they hand back what
 * they were given, and a rendering bundle built without them has none, so no
 * action link is built.
 */
#[CoversClass(ActionLinkSources::class)]
#[CoversClass(MessageRendering::class)]
#[UsesClass(NotificationTemplating::class)]
final class ActionLinkSourcesTest extends TestCase {

	public function testItHandsBackTheSourcesItWasGiven(): void {
		$urls     = $this->createMock(IURLGenerator::class);
		$objects  = $this->createMock(ObjectOperationsInterface::class);
		$registry = $this->createMock(AppDeepLinksInterface::class);

		$links = new ActionLinkSources(urlGenerator: $urls, objectService: $objects, deepLinkRegistry: $registry);

		$this->assertSame($urls, $links->urlGenerator);
		$this->assertSame($objects, $links->objectService);
		$this->assertSame($registry, $links->deepLinkRegistry);
	}

	public function testARenderingBundleWithoutSourcesBuildsNoLinks(): void {
		$rendering = new MessageRendering(templating: new NotificationTemplating(logger: new NullLogger()));

		$this->assertNull($rendering->links->urlGenerator);
		$this->assertNull($rendering->links->objectService);
		$this->assertNull($rendering->links->deepLinkRegistry);
		$this->assertNull($rendering->l10n);
	}
}
