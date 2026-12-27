<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Consumer;

use OCA\OpenRegister\Service\Consumer\RsaSignatureAlgorithms;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/authorization-service-public-hardened/specs/auth-system/spec.md
 */
class RsaSignatureAlgorithmsTest extends TestCase {

	public function testEveryRsaAndPssNameMapsToItsAlgorithm(): void {
		$algorithms = new RsaSignatureAlgorithms();
		foreach (['RS256', 'RS384', 'RS512', 'PS256', 'PS384', 'PS512'] as $name) {
			$this->assertSame($name, $algorithms->named(algorithm: $name)?->name());
		}
	}

	public function testAnyOtherNameIsRefused(): void {
		$algorithms = new RsaSignatureAlgorithms();
		$this->assertNull($algorithms->named(algorithm: 'HS256'));
		$this->assertNull($algorithms->named(algorithm: 'none'));
	}
}
