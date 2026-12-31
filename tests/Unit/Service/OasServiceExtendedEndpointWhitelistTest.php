<?php

/**
 * The extended endpoints OasService documents come from its whitelist, and only from it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\OasService;
use OCA\OpenRegister\Service\OasSources;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;

/**
 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md#task-4.2
 */
#[CoversClass(\OCA\OpenRegister\Service\OasService::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\OasSources::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\OasNames::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\OasPropertySanitizer::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\OasRbacAnnotator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\OasReferenceRepair::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\NlGovConformance::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\NlGovDocumentRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\NlGovFindings::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\NlGovDateTimeRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\NlGovErrorRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\NlGovDocumentInfoRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\NlGovMarker::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\NlGovRuleCatalogue::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\EffectiveAuthorization::class)]
#[UsesClass(\OCA\OpenRegister\Formats\SemVerFormat::class)]
#[UsesClass(\OCA\OpenRegister\Formats\FormatFactory::class)]
class OasServiceExtendedEndpointWhitelistTest extends TestCase {

	public function testTheShippedWhitelistDocumentsNoExtendedEndpoint(): void {
		$service = new OasService(sources: $this->sources());

		$this->assertSame([], $this->endpointsOf($service));
		$this->assertSame([], $this->extendedPathsOf($service));
	}

	public function testOnlyTheWhitelistedEndpointsAreDocumentedUnderTheObjectPath(): void {
		$service = new class(sources: $this->sources()) extends OasService {
			protected function includedExtendedEndpoints(): array {
				return ['lock', 'audit-trails'];
			}
		};

		$paths = $this->extendedPathsOf($service);

		$this->assertSame(
			['/objects/reg/item/{id}/lock', '/objects/reg/item/{id}/audit-trails'],
			array_keys($paths)
		);
		$this->assertSame(['post'], array_keys($paths['/objects/reg/item/{id}/lock']));
		$this->assertSame(['get'], array_keys($paths['/objects/reg/item/{id}/audit-trails']));
	}

	public function testAWhitelistedNameWithoutAnOperationAddsNoPath(): void {
		$service = new class(sources: $this->sources()) extends OasService {
			protected function includedExtendedEndpoints(): array {
				return ['not-an-endpoint', 'unlock'];
			}
		};

		$this->assertSame(['/objects/reg/item/{id}/unlock'], array_keys($this->extendedPathsOf($service)));
	}

	private function sources(): OasSources {
		return new OasSources(
			$this->createMock(RegisterMapper::class),
			$this->createMock(SchemaMapper::class),
			$this->createMock(IURLGenerator::class)
		);
	}

	/**
	 * @param OasService $service The service under test.
	 *
	 * @return list<string>
	 */
	private function endpointsOf(OasService $service): array {
		return (new ReflectionMethod(OasService::class, 'includedExtendedEndpoints'))->invoke($service);
	}

	/**
	 * Run addExtendedPaths for register `reg`, schema `item` on an empty document.
	 *
	 * @param OasService $service The service under test.
	 *
	 * @return array<string, mixed> The paths it added.
	 */
	private function extendedPathsOf(OasService $service): array {
		$register = new Register();
		$register->setTitle('Reg');
		$register->setSlug('reg');
		$schema = new Schema();
		$schema->setTitle('Item');
		$schema->setSlug('item');
		$schema->setProperties([]);

		$oas = new ReflectionProperty(OasService::class, 'oas');
		$oas->setValue($service, ['paths' => []]);
		(new ReflectionMethod(OasService::class, 'addExtendedPaths'))->invoke($service, $register, $schema);

		return $oas->getValue($service)['paths'];
	}
}
