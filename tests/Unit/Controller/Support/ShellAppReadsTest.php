<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/apphost-boilerplate/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\Support\ShellAppReads;
use OCA\OpenRegister\Service\OrganisationServiceInterface;
use OCA\OpenRegister\Tests\Support\FunctionShadow;
use OCP\IConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

class ShellAppReadsTest extends TestCase {
	private IConfig&MockObject $config;

	protected function setUp(): void {
		parent::setUp();
		$this->config = $this->createMock(IConfig::class);
	}

	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();
	}

	public function testWithoutOrganisationsADisabledRoadmapIsTheOnlyEntry(): void {
		$this->config->method('getAppValue')->willReturn('0');

		$this->assertSame(['features_roadmap_disabled' => true], (new ShellAppReads($this->config))->entries());
	}

	public function testOrganisationsComeBeforeTheRoadmapAndAnEnabledRoadmapCarriesTheManifest(): void {
		$this->config->method('getAppValue')->willReturn('1');
		$organisations = $this->createMock(OrganisationServiceInterface::class);
		$organisations->method('getUserOrganisationStats')->willReturn(['total' => 1]);

		$entries = (new ShellAppReads($this->config, $organisations))->entries();

		$this->assertSame(['organisations', 'features_roadmap_disabled', 'features_roadmap_features'], array_keys($entries));
		$this->assertSame(['total' => 1], $entries['organisations']);
		$this->assertFalse($entries['features_roadmap_disabled']);
	}

	public function testFailedReadsAreLeftOutAndLogged(): void {
		$this->config->method('getAppValue')->willThrowException(new RuntimeException('config down'));
		$organisations = $this->createMock(OrganisationServiceInterface::class);
		$organisations->method('getUserOrganisationStats')->willThrowException(new RuntimeException('db down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->exactly(2))->method('warning');

		$this->assertSame([], (new ShellAppReads($this->config, $organisations, $logger))->entries());
	}

	public function testAMissingManifestIsNull(): void {
		$this->assertNull((new ShellAppReads($this->config))->featuresManifest(sys_get_temp_dir().'/or-no-such-app-'.bin2hex(random_bytes(4))));
	}

	public function testAnEnabledRoadmapWithoutAReadableShippedManifestCarriesNoFeatures(): void {
		$this->config->method('getAppValue')->willReturn('1');
		FunctionShadow::override('is_readable', static fn (array $args, callable $real): mixed => false);

		$this->assertSame(['features_roadmap_disabled' => false], (new ShellAppReads($this->config))->entries());
	}
}
