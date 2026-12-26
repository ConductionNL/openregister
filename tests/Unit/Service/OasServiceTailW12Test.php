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
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;

/**
 * A document without an OAuth flow, a schema object without a configuration
 * and a path item that is not an operation map.
 *
 * @covers \OCA\OpenRegister\Service\OasService
 * @uses \OCA\OpenRegister\Db\Register
 * @uses \OCA\OpenRegister\Db\Schema
 * @uses \OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization
 * @uses \OCA\OpenRegister\Exception\OasValidationException
 * @uses \OCA\OpenRegister\Formats\FormatFactory
 * @uses \OCA\OpenRegister\Formats\SemVerFormat
 * @uses \OCA\OpenRegister\Service\Authorization\RbacGroupCollector
 * @uses \OCA\OpenRegister\Service\OasSources
 * @uses \OCA\OpenRegister\Service\Oas\NlGovConformance
 * @uses \OCA\OpenRegister\Service\Oas\NlGovDateTimeRules
 * @uses \OCA\OpenRegister\Service\Oas\NlGovDocumentInfoRules
 * @uses \OCA\OpenRegister\Service\Oas\NlGovDocumentRules
 * @uses \OCA\OpenRegister\Service\Oas\NlGovErrorRules
 * @uses \OCA\OpenRegister\Service\Oas\NlGovFindings
 * @uses \OCA\OpenRegister\Service\Oas\NlGovMarker
 * @uses \OCA\OpenRegister\Service\Oas\NlGovRuleCatalogue
 * @uses \OCA\OpenRegister\Service\Oas\OasByKeyPaths
 * @uses \OCA\OpenRegister\Service\Oas\OasExtendedTypes
 * @uses \OCA\OpenRegister\Service\Oas\OasIssue
 * @uses \OCA\OpenRegister\Service\Oas\OasNames
 * @uses \OCA\OpenRegister\Service\Oas\OasPropertySanitizer
 * @uses \OCA\OpenRegister\Service\Oas\OasRbacAnnotator
 * @uses \OCA\OpenRegister\Service\Oas\OasReferenceRepair
 * @uses \OCA\OpenRegister\Service\Oas\OasValidationReport
 * @uses \OCA\OpenRegister\Service\Rbac\AggregateVisibility
 * @uses \OCA\OpenRegister\Service\Rbac\EffectiveAuthorization
 * @uses \OCA\OpenRegister\Service\Schemas\SchemaCatalogue
 * @uses \OCA\OpenRegister\Service\Schemas\SchemaDeclarationValidators
 * @uses \OCA\OpenRegister\Service\Schemas\RelationDeclarationValidators
 * @uses \OCA\OpenRegister\Service\Schemas\UniqueConstraintEvaluator
 *
 * @spec openspec/specs/oas-generation/spec.md
 */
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
