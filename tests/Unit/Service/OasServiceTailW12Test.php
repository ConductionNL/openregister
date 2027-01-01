<?php

/**
 * The short-circuits of OasService a generated document never reaches.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Oas\OasNamingRepair;
use OCA\OpenRegister\Service\OasService;
use OCA\OpenRegister\Service\OasSources;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;

/**
 * A document without an OAuth flow, a schema object without a configuration
 * and a path item that is not an operation map.
 *
 * @spec openspec/specs/oas-generation/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Service\OasService::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization::class)]
#[UsesClass(\OCA\OpenRegister\Exception\OasValidationException::class)]
#[UsesClass(\OCA\OpenRegister\Formats\FormatFactory::class)]
#[UsesClass(\OCA\OpenRegister\Formats\SemVerFormat::class)]
#[UsesClass(\OCA\OpenRegister\Service\Authorization\RbacGroupCollector::class)]
#[UsesClass(\OCA\OpenRegister\Service\OasSources::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\NlGovConformance::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\NlGovDateTimeRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\NlGovDocumentInfoRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\NlGovDocumentRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\NlGovErrorRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\NlGovFindings::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\NlGovMarker::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\NlGovRuleCatalogue::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\OasByKeyPaths::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\OasExtendedTypes::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\OasIssue::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\OasNames::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\OasPropertySanitizer::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\OasRbacAnnotator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\OasReferenceRepair::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\OasValidationReport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AggregateVisibility::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\EffectiveAuthorization::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\SchemaCatalogue::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\SchemaDeclarationValidators::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\UniqueConstraintEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\OasNamingRepair::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Oas\OasIntegrityValidator::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Oas\OasMetaChecks::class)]
final class OasServiceTailW12Test extends TestCase {

	private OasService $service;

	protected function setUp(): void {
		parent::setUp();
		$urlGenerator = $this->createMock(IURLGenerator::class);
		$urlGenerator->method('getAbsoluteURL')->willReturnCallback(static fn (string $path): string => 'https://nc.example' . $path);

		$this->service = new OasService(
			new OasSources($this->createMock(RegisterMapper::class), $this->createMock(SchemaMapper::class), $urlGenerator)
		);
	}

	private function call(string $name, mixed ...$args): mixed {
		return (new ReflectionMethod(OasService::class, $name))->invoke($this->service, ...$args);
	}

	private function setOas(array $oas): void {
		(new ReflectionProperty(OasService::class, 'oas'))->setValue($this->service, $oas);
	}

	private function oas(): array {
		return (new ReflectionProperty(OasService::class, 'oas'))->getValue($this->service);
	}

	public function testADocumentWithoutAnOauthFlowOnlyGetsAnAbsoluteServer(): void {
		$this->setOas(['components' => ['securitySchemes' => ['basicAuth' => ['type' => 'http']]]]);

		$this->call('anchorServerUrls');

		$this->assertSame(
			[
				'components' => ['securitySchemes' => ['basicAuth' => ['type' => 'http']]],
				'servers' => [['url' => 'https://nc.example/apps/openregister/api', 'description' => 'OpenRegister API Server']],
			],
			$this->oas()
		);
	}

	public function testAnAuthorizationCodeFlowThatIsNotAMapIsLeftAlone(): void {
		$this->setOas(['components' => ['securitySchemes' => ['oauth2' => ['flows' => ['authorizationCode' => '/authorize']]]]]);

		$this->call('anchorServerUrls');

		$this->assertSame('/authorize', $this->oas()['components']['securitySchemes']['oauth2']['flows']['authorizationCode']);
	}

	public function testASchemaObjectWithoutAConfigurationDocumentsNoUpsert(): void {
		$operation = ['operationId' => 'createThing', 'parameters' => [], 'responses' => ['201' => ['description' => 'Created']]];

		$this->assertSame($operation, $this->call('withUpsertOnKey', $operation, new \stdClass()));
	}

	public function testAPathItemThatIsNotAMapUsesNoTag(): void {
		$this->setOas(
			[
				'paths' => [
					'/broken' => 'not-an-operation-map',
					'/things' => ['get' => ['tags' => ['Things']], 'post' => ['tags' => ['Things', '']]],
				],
			]
		);

		$repair = new OasNamingRepair();
		(new ReflectionProperty(OasNamingRepair::class, 'oas'))->setValue($repair, $this->oas());
		$usedTags = (new ReflectionMethod(OasNamingRepair::class, 'usedTags'))->invoke($repair);

		$this->assertSame(['Things' => ['paths./things.get', 'paths./things.post']], $usedTags);
	}
}//end class
