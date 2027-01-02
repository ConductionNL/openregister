<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\AccessLinkDomain;
use OCA\OpenRegister\Controller\Support\AccessLinkPublishing;
use OCA\OpenRegister\Kernel\Contracts\AccessLinkReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\AccessLinkMintGuardInterface;
use OCA\OpenRegister\Service\Sharing\AccessLinkActsInterface;
use OCA\OpenRegister\Service\Sharing\AccessLinkServiceInterface;
use OCA\OpenRegister\Service\Sharing\AccessLinkSubjectLinks;
use OCA\OpenRegister\Service\Sharing\LinkJourneyGuard;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins the publishing bundle of the access link API: it hands back the exact
 * services it was given, leaves the journey guard out unless one is passed
 * (so every `edit` link is refused), and is what the domain bundle exposes.
 */
#[CoversClass(AccessLinkPublishing::class)]
#[CoversClass(AccessLinkDomain::class)]
final class AccessLinkPublishingTest extends TestCase {

	public function testItHandsBackTheServicesItWasGiven(): void {
		$mintGuard    = $this->createMock(AccessLinkMintGuardInterface::class);
		$subjectLinks = $this->createMock(AccessLinkSubjectLinks::class);
		$journeys     = $this->createMock(LinkJourneyGuard::class);

		$publishing = new AccessLinkPublishing(mintGuard: $mintGuard, subjectLinks: $subjectLinks, journeys: $journeys);

		$this->assertSame($mintGuard, $publishing->mintGuard);
		$this->assertSame($subjectLinks, $publishing->subjectLinks);
		$this->assertSame($journeys, $publishing->journeys);
	}

	public function testWithoutAJourneyGuardEveryEditLinkIsRefused(): void {
		$publishing = new AccessLinkPublishing(
			mintGuard: $this->createMock(AccessLinkMintGuardInterface::class),
			subjectLinks: $this->createMock(AccessLinkSubjectLinks::class),
		);

		$this->assertNull($publishing->journeys);
	}

	public function testTheDomainBundleExposesThePublishingServices(): void {
		$links      = $this->createMock(AccessLinkServiceInterface::class);
		$reader     = $this->createMock(AccessLinkReaderInterface::class);
		$acts       = $this->createMock(AccessLinkActsInterface::class);
		$publishing = new AccessLinkPublishing(
			mintGuard: $this->createMock(AccessLinkMintGuardInterface::class),
			subjectLinks: $this->createMock(AccessLinkSubjectLinks::class),
		);

		$domain = new AccessLinkDomain(links: $links, reader: $reader, acts: $acts, publishing: $publishing);

		$this->assertSame($links, $domain->links);
		$this->assertSame($reader, $domain->reader);
		$this->assertSame($acts, $domain->acts);
		$this->assertSame($publishing, $domain->publishing);
	}
}
