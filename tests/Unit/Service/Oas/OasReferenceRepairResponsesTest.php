<?php

/**
 * Unit tests for repairing a dangling reference inside a response schema.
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
 * @spec openspec/specs/oas-validation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Oas;

use OCA\OpenRegister\Service\Oas\OasReferenceRepair;
use OCA\OpenRegister\Service\Oas\OasValidationReport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A dangling $ref in a response schema is substituted in the document, the same way as in a component,
 * so the document says what the report says was done.
 */
#[CoversClass(\OCA\OpenRegister\Service\Oas\OasReferenceRepair::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Oas\OasIssue::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Oas\OasValidationReport::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Oas\OasDocumentReferenceWalk::class)]
class OasReferenceRepairResponsesTest extends TestCase {

	/**
	 * The response schema is repaired in place, exactly as the same dangling ref in a component is.
	 *
	 * @return void
	 */
	public function testADanglingResponseRefIsSubstitutedInTheDocument(): void {
		$dangling = ['$ref' => '#/components/schemas/Missing'];
		$oas      = [
			'components' => ['schemas' => ['Known' => ['type' => 'object'], 'Holder' => ['type' => 'object', 'properties' => ['x' => $dangling]]]],
			'paths'      => ['/x' => ['get' => ['responses' => ['200' => ['content' => ['application/json' => ['schema' => $dangling]]]]]]],
		];
		$report = new OasValidationReport();

		(new OasReferenceRepair(componentNames: ['Known', 'Holder'], report: $report))->repairDocument(oas: $oas);

		$repaired = $oas['paths']['/x']['get']['responses']['200']['content']['application/json']['schema'];
		$this->assertArrayNotHasKey(key: '$ref', array: $repaired, message: 'the dangling reference is gone from the document');
		$this->assertSame(expected: $oas['components']['schemas']['Holder']['properties']['x'], actual: $repaired, message: 'repaired as a component is');
		$this->assertContains(
			needle: 'paths./x.get.responses.200.$ref',
			haystack: array_column(array: $report->getIssues(), column_key: 'path')
		);

	}//end testADanglingResponseRefIsSubstitutedInTheDocument()
	/**
	 * A dangling $ref in a request body, or in a response's non-JSON media type, is repaired as well.
	 *
	 * @return void
	 */
	public function testADanglingRequestBodyAndLdJsonRefIsSubstituted(): void {
		$dangling = ['$ref' => '#/components/schemas/Missing'];
		$known    = ['$ref' => '#/components/schemas/Known'];
		$oas      = [
			'components' => ['schemas' => ['Known' => ['type' => 'object']]],
			'paths'      => [
				'/x' => [
					'post' => [
						'requestBody' => ['content' => ['application/json' => ['schema' => $dangling]]],
						'responses'   => ['201' => ['content' => ['application/ld+json' => ['schema' => $dangling], 'application/json' => ['schema' => $known]]]],
					],
				],
			],
		];
		$report = new OasValidationReport();

		(new OasReferenceRepair(componentNames: ['Known'], report: $report))->repairDocument(oas: $oas);

		$post = $oas['paths']['/x']['post'];
		$this->assertArrayNotHasKey(key: '$ref', array: $post['requestBody']['content']['application/json']['schema']);
		$this->assertArrayNotHasKey(key: '$ref', array: $post['responses']['201']['content']['application/ld+json']['schema']);
		$kept = $post['responses']['201']['content']['application/json']['schema'];
		$this->assertSame(expected: $known, actual: $kept, message: 'a valid reference is kept');
		$paths = array_column(array: $report->getIssues(), column_key: 'path');
		$this->assertContains(needle: 'paths./x.post.requestBody.$ref', haystack: $paths);
		$this->assertContains(needle: 'paths./x.post.responses.201.$ref', haystack: $paths);

	}//end testADanglingRequestBodyAndLdJsonRefIsSubstituted()
}//end class
