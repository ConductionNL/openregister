<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Organisation;

use OCA\OpenRegister\Kernel\Contracts\PromotionLandingInterface;
use OCA\OpenRegister\Service\Organisation\PromotionPackageReaderInterface;
use OCA\OpenRegister\Service\Organisation\PromotionTransport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The bundle hands back exactly the ports it was given.
 */
#[CoversClass(\OCA\OpenRegister\Service\Organisation\PromotionTransport::class)]
class PromotionTransportTest extends TestCase {
	public function testItCarriesTheReaderAndTheLandingItWasGiven(): void {
		$package = $this->createMock(PromotionPackageReaderInterface::class);
		$landing = $this->createMock(PromotionLandingInterface::class);

		$transport = new PromotionTransport(package: $package, landing: $landing);

		$this->assertSame($package, $transport->package);
		$this->assertSame($landing, $transport->landing);
	}
}
