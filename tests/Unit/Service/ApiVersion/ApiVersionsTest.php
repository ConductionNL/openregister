<?php

/**
 * ApiVersions delegates to the catalogue, the negotiator and the capabilities service.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ApiVersion
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\ApiVersion;

use OCA\OpenRegister\Kernel\Contracts\Core\ApiVersionsInterface;
use OCA\OpenRegister\Service\ApiVersion\ApiCapabilitiesServiceInterface;
use OCA\OpenRegister\Service\ApiVersion\ApiVersion;
use OCA\OpenRegister\Service\ApiVersion\ApiVersionCatalogueInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ApiVersionNegotiationInterface;
use OCA\OpenRegister\Service\ApiVersion\ApiVersionNegotiatorInterface;
use OCA\OpenRegister\Service\ApiVersion\ApiVersions;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;

/**
 * Each method passes its arguments on unchanged and returns what the service does.
 */
final class ApiVersionsTest extends TestCase {

	public function testEachAnswerComesFromItsService(): void {
		$version     = $this->createMock(ApiVersion::class);
		$negotiation = $this->createMock(ApiVersionNegotiationInterface::class);
		$request     = $this->createMock(IRequest::class);

		$catalogue = $this->createMock(ApiVersionCatalogueInterface::class);
		$catalogue->expects($this->once())->method('all')->willReturn(['1' => $version]);
		$catalogue->expects($this->once())->method('current')->willReturn($version);

		$negotiator = $this->createMock(ApiVersionNegotiatorInterface::class);
		$negotiator->expects($this->once())->method('negotiate')->with($request)->willReturn($negotiation);
		$negotiator->expects($this->once())->method('acceptableIdentifiers')->willReturn(['1', '2']);

		$capabilities = $this->createMock(ApiCapabilitiesServiceInterface::class);
		$capabilities->expects($this->once())->method('publicCapabilities')->willReturn(['versions' => ['1']]);

		$versions = new ApiVersions(catalogue: $catalogue, negotiator: $negotiator, capabilities: $capabilities);

		$this->assertSame(['1' => $version], $versions->all());
		$this->assertSame($version, $versions->current());
		$this->assertSame($negotiation, $versions->negotiate(request: $request));
		$this->assertSame(['versions' => ['1']], $versions->publicCapabilities());
		$this->assertSame(['1', '2'], $versions->acceptableIdentifiers());
	}

	public function testTheDeclarationReadsComeFromTheCatalogue(): void {
		$declarations = [['id' => '1', 'status' => 'supported']];

		$catalogue = $this->createMock(ApiVersionCatalogueInterface::class);
		$catalogue->expects($this->once())->method('rejections')->willReturn(['2' => 'no successor']);
		$catalogue->expects($this->once())->method('inspect')->with($declarations)->willReturn(['*' => 'refused']);

		$versions = new ApiVersions(
			catalogue: $catalogue,
			negotiator: $this->createMock(ApiVersionNegotiatorInterface::class),
			capabilities: $this->createMock(ApiCapabilitiesServiceInterface::class),
		);

		$this->assertSame(['2' => 'no successor'], $versions->rejections());
		$this->assertSame(['*' => 'refused'], $versions->inspect(declarations: $declarations));
	}

	public function testThePortsDeclarationKeyIsTheCataloguesKey(): void {
		$this->assertSame('api_versions', ApiVersionsInterface::DECLARATION_CONFIG_KEY);
		$this->assertSame(ApiVersionCatalogueInterface::CONFIG_KEY, ApiVersionsInterface::DECLARATION_CONFIG_KEY);
	}

	public function testThePortsResponseHeaderIsTheNegotiatorsLiteral(): void {
		$this->assertSame(ApiVersionNegotiatorInterface::RESPONSE_HEADER, ApiVersionsInterface::RESPONSE_HEADER);
	}
}
