<?php

/**
 * Tests for the closed list of leak routes a redacted copy is verified against.
 *
 * The verifier refuses to call a copy clean unless every route was examined, so
 * the list and its descriptions must stay in step: every route is listed once,
 * every listed route has a description for the operator, and no description
 * exists for a route that is not listed.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Anonymisation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-the-written-copy-cannot-be-read-back-req-rrs-001-carried-from-filinq-req-rwb-01
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Anonymisation;

use OCA\OpenRegister\Service\Anonymisation\RedactionLeakRoute;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for RedactionLeakRoute.
 */
class RedactionLeakRouteTest extends TestCase {

	public function testEveryRouteIsListedOnceInTheOrderTheyAreExamined(): void {
		$this->assertSame(
			[
				'text_under_mark',
				'embedded_preview',
				'xmp',
				'exif',
				'incremental_update',
				'annotations_and_fields',
				'embedded_attachment',
			],
			RedactionLeakRoute::ALL
		);
		$this->assertSame(RedactionLeakRoute::ALL, array_values(array_unique(RedactionLeakRoute::ALL)));
	}

	public function testEveryListedRouteHasADescriptionAndNoOtherRouteDoes(): void {
		$described = array_keys(RedactionLeakRoute::DESCRIPTIONS);
		$listed    = RedactionLeakRoute::ALL;
		sort($described);
		sort($listed);

		$this->assertSame($listed, $described);
	}

	public function testEveryDescriptionIsReadableText(): void {
		foreach (RedactionLeakRoute::DESCRIPTIONS as $route => $description) {
			$this->assertNotSame('', trim($description), "Route $route has an empty description.");
		}
		$this->assertCount(
			count(RedactionLeakRoute::DESCRIPTIONS),
			array_unique(RedactionLeakRoute::DESCRIPTIONS),
			'Two routes share one description, so an operator could not tell them apart.'
		);
	}
}
