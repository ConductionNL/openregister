<?php

/**
 * Unit tests for the OpenAPI 3.1 meta-schema pass and the logging of validation issues.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/oas-validation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\OasValidationException;
use OCA\OpenRegister\Service\Oas\OasMetaChecks;
use OCA\OpenRegister\Service\Oas\OasMetaSchemaCheck;
use OCA\OpenRegister\Service\Oas\OasRequestValidator;
use OCA\OpenRegister\Service\OasService;
use OCA\OpenRegister\Service\OasSources;
use OCA\OpenRegister\Tests\Support\FunctionShadow;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Meta-schema violations become report errors, are logged once each, and make a strict run fail;
 * a validator that throws never blocks generation.
 */
#[CoversClass(\OCA\OpenRegister\Service\OasService::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\NlGovConformance::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\NlGovDocumentRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\NlGovFindings::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\NlGovDateTimeRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\NlGovErrorRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\NlGovDocumentInfoRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\NlGovMarker::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\NlGovRuleCatalogue::class)]
#[UsesClass(\OCA\OpenRegister\Formats\SemVerFormat::class)]
#[UsesClass(\OCA\OpenRegister\Formats\FormatFactory::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register\RegisterSchemaIds::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization::class)]
#[UsesClass(\OCA\OpenRegister\Service\OasSources::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\OasIssue::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\OasNames::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\OasPropertySanitizer::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\OasRbacAnnotator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\OasReferenceRepair::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\OasValidationReport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AggregateVisibility::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\EffectiveAuthorization::class)]
#[UsesClass(\OCA\OpenRegister\Exception\OasValidationException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\OasMetaSchemaCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\OasExtendedTypes::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\SchemaCatalogue::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\OasIssueLog::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\OasMetaChecks::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Oas\OasDocumentReferenceWalk::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Oas\OasIntegrityValidator::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Oas\OasNamingRepair::class)]
class OasServiceMetaSchemaTest extends TestCase {

	/**
	 * The logger, mocked.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The meta-schema validator, mocked.
	 *
	 * @var OasRequestValidator&MockObject
	 */
	private OasRequestValidator&MockObject $validator;

	/**
	 * Build the shared mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->logger    = $this->createMock(LoggerInterface::class);
		$this->validator = $this->createMock(OasRequestValidator::class);

	}//end setUp()

	/**
	 * Drop the function overrides.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();

	}//end tearDown()

	/**
	 * Make file_get_contents() answer $content for files with this basename; the rest read normally.
	 *
	 * @param string       $basename The file's basename.
	 * @param string|false $content  What the read answers.
	 *
	 * @return void
	 */
	private static function readAs(string $basename, string|false $content): void {
		FunctionShadow::override(
			'file_get_contents',
			static fn (array $args, callable $real): string|false => (basename((string) $args[0]) === $basename) ? $content : $real(...$args)
		);

	}//end readAs()

	/**
	 * A service over no registers, with the validator and logger.
	 *
	 * @param bool          $withValidator Whether to hand it the meta-schema validator.
	 * @param list<Register> $registerList  The registers.
	 * @param list<Schema>   $schemaList    The schemas the mapper returns.
	 *
	 * @return OasService
	 */
	private function service(bool $withValidator = true, array $registerList = [], array $schemaList = []): OasService {
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('findAll')->willReturn($registerList);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('findMultiple')->willReturn($schemaList);
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('getAbsoluteURL')->willReturnCallback(static fn (string $path): string => 'https://or.example' . $path);

		return new OasService(
			new OasSources($registers, $schemas, $urls, $this->logger),
			$withValidator === true ? new OasMetaChecks($this->validator) : null
		);

	}//end service()

	/**
	 * The validator is asked about the generated document against the vendored 3.1 meta-schema.
	 *
	 * @return void
	 */
	public function testTheDocumentIsValidatedAgainstTheVendoredMetaSchema(): void {
		$this->validator->expects($this->once())
			->method('validate')
			->with(
				$this->callback(static fn (array $oas): bool => $oas['servers'][0]['url'] === 'https://or.example/apps/openregister/api'),
				$this->callback(static fn (array $meta): bool => str_contains((string)($meta['$id'] ?? ''), 'spec.openapis.org/oas/3.1'))
			)
			->willReturn([]);

		$this->service()->createOas();

	}//end testTheDocumentIsValidatedAgainstTheVendoredMetaSchema()

	/**
	 * Each violation becomes an error in the report and is logged at error level.
	 *
	 * @return void
	 */
	public function testAViolationIsReportedAndLoggedAsAnError(): void {
		$this->validator->method('validate')->willReturn([['path' => '/paths', 'message' => 'must be object']]);
		$logged = [];
		$this->logger->method('error')->willReturnCallback(
			static function (string $message, array $context) use (&$logged): void {
				$logged[] = [$message, $context];
			}
		);

		$service = $this->service();
		$service->createOas();

		$errors = array_values(
			array_filter($service->getLastValidationReport()->getErrors(), static fn (array $e): bool => $e['code'] === 'meta-schema-violation')
		);
		$this->assertCount(1, $errors);
		$this->assertSame('/paths', $errors[0]['path']);
		$this->assertSame('OpenAPI 3.1 meta-schema violation: must be object', $errors[0]['message']);
		$this->assertContains(
			['OAS validation: OpenAPI 3.1 meta-schema violation: must be object', ['path' => '/paths', 'code' => 'meta-schema-violation']],
			$logged
		);

	}//end testAViolationIsReportedAndLoggedAsAnError()

	/**
	 * A strict run fails on a meta-schema violation.
	 *
	 * @return void
	 */
	public function testAStrictRunFailsOnAViolation(): void {
		$this->validator->method('validate')->willReturn([['path' => '/info', 'message' => 'required']]);

		$this->expectException(OasValidationException::class);

		$this->service()->createStrictOas(null);

	}//end testAStrictRunFailsOnAViolation()

	/**
	 * A throwing validator is logged and generation completes without meta-schema errors.
	 *
	 * @return void
	 */
	public function testAThrowingValidatorDoesNotBlockGeneration(): void {
		$this->validator->method('validate')->willThrowException(new RuntimeException('schema too deep'));
		$warnings = [];
		$this->logger->method('warning')->willReturnCallback(
			static function (string $message) use (&$warnings): void {
				$warnings[] = $message;
			}
		);

		$service = $this->service();
		$oas     = $service->createStrictOas(null);

		$this->assertArrayHasKey('openapi', $oas);
		$this->assertContains('[OasService] meta-schema validation pass errored: schema too deep', $warnings);
		$this->assertSame(
			[],
			array_filter($service->getLastValidationReport()->getErrors(), static fn (array $e): bool => $e['code'] === 'meta-schema-violation')
		);

	}//end testAThrowingValidatorDoesNotBlockGeneration()

	/**
	 * Without a validator no meta-schema pass runs, and a clean document logs nothing at error level.
	 *
	 * @return void
	 */
	public function testWithoutAValidatorNoMetaSchemaPassRuns(): void {
		$this->validator->expects($this->never())->method('validate');
		$this->logger->expects($this->never())->method('error');

		$service = $this->service(false);
		$service->createOas();

		$this->assertFalse($service->getLastValidationReport()->hasErrors());

	}//end testWithoutAValidatorNoMetaSchemaPassRuns()
	/**
	 * A warning (a declared tag no operation uses) is logged at warning level, not error.
	 *
	 * @return void
	 */
	public function testAWarningIsLoggedAtWarningLevel(): void {
		$register = new Register();
		$register->setId(1);
		$register->setTitle('Crm');
		$register->setSchemas([10]);
		$lonely = new Schema();
		$lonely->setId(99);
		$lonely->setTitle('Lonely');
		$lonely->setProperties(['name' => ['type' => 'string']]);

		$warnings = [];
		$this->logger->method('warning')->willReturnCallback(
			static function (string $message, array $context) use (&$warnings): void {
				$warnings[] = [$message, $context['code'] ?? null];
			}
		);
		$this->logger->expects($this->never())->method('error');

		$service = $this->service(false, [$register], [$lonely]);
		$service->createOas();

		$this->assertContains(['OAS validation: Top-level tag "Lonely" is declared but not referenced by any operation.', 'unused_tag'], $warnings);

	}//end testAWarningIsLoggedAtWarningLevel()
	/**
	 * With the remembering check wired in, the same document is judged once
	 * across generations, and its findings still reach the report every time.
	 *
	 * @return void
	 */
	public function testTheVerdictIsRememberedAcrossGenerations(): void {
		$this->validator->expects($this->once())->method('validate')->willReturn([['path' => '/paths', 'message' => 'must be object']]);
		$stored = [];
		$cache  = $this->createMock(\OCP\ICache::class);
		$cache->method('get')->willReturnCallback(static function (string $key) use (&$stored): mixed {
			return $stored[$key] ?? null;
		});
		$cache->method('set')->willReturnCallback(static function (string $key, mixed $value) use (&$stored): bool {
			$stored[$key] = $value;
			return true;
		});
		$factory = $this->createMock(\OCP\ICacheFactory::class);
		$factory->method('isAvailable')->willReturn(true);
		$factory->method('createDistributed')->willReturn($cache);

		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('findAll')->willReturn([]);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('findMultiple')->willReturn([]);
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('getAbsoluteURL')->willReturnCallback(static fn (string $path): string => 'https://or.example' . $path);
		$service = new OasService(
			new OasSources($registers, $schemas, $urls, $this->logger),
			new OasMetaChecks($this->validator, new OasMetaSchemaCheck($factory, null)),
			null
		);

		$first  = $service->createOas();
		$firstErrors = $service->getLastValidationReport()->getErrors();
		$second = $service->createOas();
		$first['x-nl-api-design-rules'] = $second['x-nl-api-design-rules'];
		$this->assertSame($first, $second);
		$this->assertSame($firstErrors, $service->getLastValidationReport()->getErrors());
		$this->assertContains('meta-schema-violation', array_column($service->getLastValidationReport()->getErrors(), 'code'));

		$this->expectException(OasValidationException::class);
		$service->createStrictOas(null);

	}//end testTheVerdictIsRememberedAcrossGenerations()

	/**
	 * With an issue log, generating the same document twice logs its issues
	 * once; the report still carries them on both runs.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/oas-validation/spec.md#requirement-validation-error-reporting
	 */
	public function testTheSameIssuesAreLoggedOnceAcrossGenerations(): void {
		$this->validator->method('validate')->willReturn([['path' => '/paths', 'message' => 'must be object']]);
		$logged = 0;
		$this->logger->method('error')->willReturnCallback(
			static function () use (&$logged): void {
				$logged++;
			}
		);
		$stored = [];
		$cache  = $this->createMock(\OCP\ICache::class);
		$cache->method('get')->willReturnCallback(static function (string $key) use (&$stored): mixed {
			return $stored[$key] ?? null;
		});
		$cache->method('set')->willReturnCallback(static function (string $key, mixed $value) use (&$stored): bool {
			$stored[$key] = $value;
			return true;
		});
		$factory = $this->createMock(\OCP\ICacheFactory::class);
		$factory->method('isAvailable')->willReturn(true);
		$factory->method('createDistributed')->willReturn($cache);

		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('findAll')->willReturn([]);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('findMultiple')->willReturn([]);
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('getAbsoluteURL')->willReturnCallback(static fn (string $path): string => 'https://or.example' . $path);
		$service = new OasService(
			new OasSources($registers, $schemas, $urls, $this->logger),
			new OasMetaChecks($this->validator),
			null,
			new \OCA\OpenRegister\Service\Oas\OasIssueLog($factory)
		);

		$service->createOas();
		$afterFirst = $logged;
		$service->createOas();

		$this->assertGreaterThan(0, $afterFirst);
		$this->assertSame($afterFirst, $logged);
		$this->assertContains('meta-schema-violation', array_column($service->getLastValidationReport()->getErrors(), 'code'));

	}//end testTheSameIssuesAreLoggedOnceAcrossGenerations()

	/**
	 * A base document that cannot be read stops the generation with its own message.
	 *
	 * @return void
	 */
	public function testAnUnreadableBaseDocumentStopsTheGeneration(): void {
		self::readAs(basename: 'BaseOas.json', content: false);
		$this->validator->expects($this->never())->method('validate');

		$this->expectException(\Exception::class);
		$this->expectExceptionMessage('Could not read base OAS file');
		$this->service()->createOas();

	}//end testAnUnreadableBaseDocumentStopsTheGeneration()

	/**
	 * A base document that is not JSON stops the generation and names the parse error.
	 *
	 * @return void
	 */
	public function testABaseDocumentThatIsNotJsonStopsTheGeneration(): void {
		self::readAs(basename: 'BaseOas.json', content: '{"openapi": ');
		$this->validator->expects($this->never())->method('validate');

		$this->expectException(\Exception::class);
		$this->expectExceptionMessage('Could not parse base OAS file: Syntax error');
		$this->service()->createOas();

	}//end testABaseDocumentThatIsNotJsonStopsTheGeneration()

	/**
	 * Without the vendored meta-schema the document is still generated, unvalidated.
	 *
	 * @return void
	 */
	public function testWithoutTheMetaSchemaTheDocumentIsNotValidated(): void {
		FunctionShadow::override(
			'file_exists',
			static fn (array $args, callable $real): bool => (basename((string) $args[0]) === 'openapi-3.1.0.json') ? false : $real(...$args)
		);
		$this->validator->expects($this->never())->method('validate');

		$oas = $this->service()->createOas();

		$this->assertSame('https://or.example/apps/openregister/api', $oas['servers'][0]['url']);

	}//end testWithoutTheMetaSchemaTheDocumentIsNotValidated()

	/**
	 * A meta-schema that is not a JSON object is no meta-schema: nothing is validated against it.
	 *
	 * @return void
	 */
	public function testAMetaSchemaThatIsNotAnObjectIsNotUsed(): void {
		self::readAs(basename: 'openapi-3.1.0.json', content: '"not a schema"');
		$this->validator->expects($this->never())->method('validate');

		$oas = $this->service()->createOas();

		$this->assertSame('https://or.example/apps/openregister/api', $oas['servers'][0]['url']);

	}//end testAMetaSchemaThatIsNotAnObjectIsNotUsed()
}//end class
