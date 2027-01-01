<?php

/**
 * OasIntegrityValidator: absolute server URLs, NLGov HTTP methods and status codes,
 * and the best-effort OpenAPI 3.1 meta-schema pass that never blocks generation.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Oas
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/oas-validation/spec.md#requirement-nlgov-api-design-rules-validation
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Oas;

use OCA\OpenRegister\Service\Oas\OasIntegrityValidator;
use OCA\OpenRegister\Service\Oas\OasMetaSchemaCheck;
use OCA\OpenRegister\Service\Oas\OasRequestValidator;
use OCA\OpenRegister\Service\Oas\OasValidationReport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Service\Oas\OasIntegrityValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\OasValidationReport::class)]
class OasIntegrityValidatorTest extends TestCase {

	/**
	 * A small document with one register path.
	 *
	 * @return array<string, mixed>
	 */
	private static function document(): array {
		return [
			'openapi' => '3.1.0',
			'info' => ['title' => 'Zaken', 'version' => '1.0.0'],
			'servers' => [['url' => 'https://example.nl/api']],
			'paths' => [
				'/zaken' => [
					'summary' => 'Zaken',
					'parameters' => [],
					'get' => ['responses' => ['200' => ['description' => 'OK']]],
				],
			],
			'components' => ['schemas' => []],
		];
	}//end document()

	/**
	 * Validate a document and return the report.
	 *
	 * @param array<string, mixed>       $oas       The document.
	 * @param OasIntegrityValidator|null $validator The validator; one without a meta validator when null.
	 *
	 * @return OasValidationReport
	 */
	private static function validated(array $oas, ?OasIntegrityValidator $validator=null): OasValidationReport {
		$report = new OasValidationReport();
		($validator ?? new OasIntegrityValidator())->validate($oas, $report);

		return $report;
	}//end validated()

	/**
	 * The paths of the issues in a list that carry one code.
	 *
	 * @param list<array<string, mixed>> $issues The issues.
	 * @param string                     $code   The code.
	 *
	 * @return list<string>
	 */
	private static function pathsWithCode(array $issues, string $code): array {
		return array_values(array_map(
			static fn (array $issue): string => (string)$issue['path'],
			array_filter($issues, static fn (array $issue): bool => ($issue['code'] ?? null) === $code)
		));
	}//end pathsWithCode()

	/**
	 * A server URL that is empty or relative is an error; an absolute one in any case is not.
	 *
	 * @return void
	 */
	public function testEveryServerUrlMustBeAbsolute(): void {
		$oas = self::document();
		$oas['servers'] = [
			['url' => 'HTTPS://example.nl/api'],
			['url' => '/apps/openregister/api'],
			['description' => 'no url'],
			['url' => 'http://localhost:8080'],
			['url' => 'ftp://example.nl'],
		];
		$errors = self::validated($oas)->getErrors();

		$this->assertSame(
			['servers.1.url', 'servers.2.url', 'servers.4.url'],
			self::pathsWithCode($errors, OasValidationReport::CODE_RELATIVE_SERVER_URL)
		);
		$this->assertStringContainsString('Got: /apps/openregister/api', $errors[0]['message']);
	}//end testEveryServerUrlMustBeAbsolute()

	/**
	 * A non-standard HTTP method is an error; path-item fields such as `summary` and `parameters` are not methods.
	 *
	 * @return void
	 */
	public function testANonStandardHttpMethodIsAnError(): void {
		$oas = self::document();
		$oas['paths']['/zaken']['PROPFIND'] = ['responses' => ['200' => ['description' => 'OK']]];
		$oas['paths']['/zaken']['DELETE'] = ['responses' => ['204' => ['description' => 'Gone']]];
		$oas['paths']['/besluiten'] = ['$ref' => '#/components/pathItems/besluiten', 'servers' => []];
		$oas['paths']['/broken'] = 'not a path item';
		$errors = self::validated($oas)->getErrors();

		$this->assertSame(['paths./zaken.PROPFIND'], self::pathsWithCode($errors, OasValidationReport::CODE_INVALID_HTTP_METHOD));
		$this->assertStringContainsString('Non-standard HTTP method "PROPFIND"', $errors[0]['message']);
	}//end testANonStandardHttpMethodIsAnError()

	/**
	 * A status code outside the NLGov set is a warning on that response; `default` and the listed codes are not.
	 *
	 * @return void
	 */
	public function testANonStandardStatusCodeIsAWarning(): void {
		$oas = self::document();
		$oas['paths']['/zaken']['get']['responses'] += ['418' => ['description' => 'Teapot'], 'default' => ['description' => 'Error']];
		$oas['paths']['/zaken']['post'] = ['responses' => ['201' => ['description' => 'Made'], '302' => ['description' => 'Moved']]];
		$oas['paths']['/zaken']['put'] = 'not an operation';
		$report = self::validated($oas);

		$this->assertSame(
			['paths./zaken.get.responses.418', 'paths./zaken.post.responses.302'],
			self::pathsWithCode($report->getWarnings(), OasValidationReport::CODE_INVALID_STATUS_CODE)
		);
		$this->assertSame([], self::pathsWithCode($report->getErrors(), OasValidationReport::CODE_INVALID_HTTP_METHOD));
	}//end testANonStandardStatusCodeIsAWarning()

	/**
	 * Without a meta validator the meta-schema pass is skipped and nothing is returned.
	 *
	 * @return void
	 */
	public function testWithoutAMetaValidatorTheMetaSchemaPassIsSkipped(): void {
		$oas = self::document();
		$report = new OasValidationReport();

		$this->assertNull((new OasIntegrityValidator())->validate($oas, $report));
		$this->assertSame([], self::pathsWithCode($report->getErrors(), 'meta-schema-violation'));
	}//end testWithoutAMetaValidatorTheMetaSchemaPassIsSkipped()

	/**
	 * The meta-schema check's errors become errors on the report, each at its own path.
	 *
	 * @return void
	 */
	public function testMetaSchemaErrorsAreReported(): void {
		$validator = $this->createMock(OasRequestValidator::class);
		$validator->expects($this->never())->method('validate');
		$check = $this->createMock(OasMetaSchemaCheck::class);
		$check->expects($this->once())->method('errors')
			->with($validator, $this->isArray(), $this->callback(static fn (array $meta): bool => isset($meta['$schema']) === true))
			->willReturn([['path' => 'info.title', 'message' => 'must be a string']]);

		$oas = self::document();
		$report = new OasValidationReport();
		$this->assertNull((new OasIntegrityValidator($validator, $check))->validate($oas, $report));

		$this->assertSame(['info.title'], self::pathsWithCode($report->getErrors(), 'meta-schema-violation'));
		$this->assertSame('OpenAPI 3.1 meta-schema violation: must be a string', $report->getErrors()[0]['message']);
	}//end testMetaSchemaErrorsAreReported()

	/**
	 * Without a meta-schema check the request validator validates the document against the meta-schema itself.
	 *
	 * @return void
	 */
	public function testWithoutAMetaSchemaCheckTheValidatorIsAskedDirectly(): void {
		$validator = $this->createMock(OasRequestValidator::class);
		$validator->expects($this->once())->method('validate')->willReturn([['path' => 'paths', 'message' => 'must be an object']]);

		$report = self::validated(self::document(), new OasIntegrityValidator($validator));

		$this->assertSame(['paths'], self::pathsWithCode($report->getErrors(), 'meta-schema-violation'));
	}//end testWithoutAMetaSchemaCheckTheValidatorIsAskedDirectly()

	/**
	 * A meta-schema pass that fails is returned as its message and does not block the other checks.
	 *
	 * @return void
	 */
	public function testAFailingMetaSchemaPassIsReturnedAndDoesNotBlock(): void {
		$validator = $this->createMock(OasRequestValidator::class);
		$validator->method('validate')->willThrowException(new RuntimeException('validator crashed'));

		$oas = self::document();
		$oas['servers'] = [['url' => 'relative']];
		$report = new OasValidationReport();

		$this->assertSame('validator crashed', (new OasIntegrityValidator($validator))->validate($oas, $report));
		$this->assertSame(['servers.0.url'], self::pathsWithCode($report->getErrors(), OasValidationReport::CODE_RELATIVE_SERVER_URL));
	}//end testAFailingMetaSchemaPassIsReturnedAndDoesNotBlock()
}//end class
