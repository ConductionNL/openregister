<?php

/**
 * Direct tests for UrnService::buildFor(): urn:nl-or:<instance>:<register>:<schema>:<id>, lower-cased, with the
 * instance from the configured override or else the base url's host.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\Urn\UrnCatalogLookup;
use OCA\OpenRegister\Service\Urn\UrnInstanceSlug;
use OCA\OpenRegister\Service\Urn\UrnMoveTrail;
use OCA\OpenRegister\Service\UrnService;
use OCP\IAppConfig;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\UrnService::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ObjectRef::class)]
#[UsesClass(\OCA\OpenRegister\Service\Urn\UrnCatalogLookup::class)]
#[UsesClass(\OCA\OpenRegister\Service\Urn\UrnInstanceSlug::class)]
#[UsesClass(\OCA\OpenRegister\Service\Urn\UrnMoveTrail::class)]
final class UrnBuildForTest extends TestCase {

	/**
	 * A service with the given instance override and base url.
	 *
	 * @param string $instance The configured instance, '' for none.
	 * @param string $baseUrl  The absolute base url.
	 *
	 * @return UrnService
	 */
	private function service(string $instance, string $baseUrl='https://open.zuiddrecht.example/'): UrnService {
		$config = $this->createStub(IAppConfig::class);
		$config->method('getValueString')->willReturn($instance);
		$urls = $this->createStub(IURLGenerator::class);
		$urls->method('getAbsoluteURL')->willReturn($baseUrl);

		$logger = $this->createStub(LoggerInterface::class);

		return new UrnService(
			lookup: new UrnCatalogLookup(catalog: $this->createStub(SchemaCatalogInterface::class), logger: $logger),
			urlGenerator: $urls,
			moves: new UrnMoveTrail(trail: $this->createStub(AuditTrailMapperInterface::class), logger: $logger),
			instance: new UrnInstanceSlug(appConfig: $config, urlGenerator: $urls)
		);
	}

	/**
	 * Every part is lower-cased and the instance comes from the base url host.
	 *
	 * @return void
	 */
	public function testThePartsAreLowerCasedUnderTheHostInstance(): void {
		$this->assertSame(
			'urn:nl-or:open-zuiddrecht-example:zaken:zaaktype:abc-def',
			$this->service('')->buildFor(new ObjectRef('Zaken', 'ZaakType', 'ABC-def'))
		);
	}

	/**
	 * Numeric register and schema references are written as numbers.
	 *
	 * @return void
	 */
	public function testNumericReferencesAreWrittenAsNumbers(): void {
		$this->assertSame('urn:nl-or:open-zuiddrecht-example:3:12:x', $this->service('')->buildFor(new ObjectRef(3, 12, 'x')));
	}

	/**
	 * A configured instance wins over the host, and is slugged.
	 *
	 * @return void
	 */
	public function testAConfiguredInstanceWinsAndIsSlugged(): void {
		$this->assertSame(
			'urn:nl-or:gemeente-zuiddrecht:r:s:1',
			$this->service('  Gemeente Zuiddrecht!! ')->buildFor(new ObjectRef('r', 's', '1'))
		);
	}

	/**
	 * Without a usable base url the instance is localhost.
	 *
	 * @return void
	 */
	public function testWithoutAHostTheInstanceIsLocalhost(): void {
		$this->assertSame('urn:nl-or:localhost:r:s:1', $this->service('', '/')->buildFor(new ObjectRef('r', 's', '1')));
	}
}//end class
