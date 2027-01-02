<?php

/**
 * Unit tests for the OData refusals.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\OData
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit and static call helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search\Service\OData;

use OCA\OpenRegister\Kernel\Contracts\ReadPurposeRefusalReaderInterface;
use OCA\OpenRegister\Search\Service\OData\ODataRefusal;
use PHPUnit\Framework\TestCase;

/**
 * Each refusal carries the status and the OData error body the endpoint answers with.
 */
final class ODataRefusalTest extends TestCase {

	/**
	 * A bad option is a 400 in the OData error format, naming the option.
	 *
	 * @return void
	 */
	public function testABadRequestIsA400NamingTheOption(): void {
		$refusal = ODataRefusal::badRequest('Unsupported $apply');

		$this->assertSame(400, $refusal->status);
		$this->assertSame('Unsupported $apply', $refusal->getMessage());
		$this->assertSame(['error' => ['code' => 'BadRequest', 'message' => 'Unsupported $apply']], $refusal->body);
	}//end testABadRequestIsA400NamingTheOption()

	/**
	 * Unknown and unreadable entity sets give the same 404.
	 *
	 * @return void
	 */
	public function testNotFoundIsAlwaysTheSame404(): void {
		$refusal = ODataRefusal::notFound();

		$this->assertSame(404, $refusal->status);
		$this->assertSame('Not Found', $refusal->getMessage());
		$this->assertSame(['error' => ['code' => 'NotFound', 'message' => 'Not Found']], $refusal->body);
	}//end testNotFoundIsAlwaysTheSame404()

	/**
	 * A purpose refusal is answered with the status and body of the REST refusal it wraps.
	 *
	 * @return void
	 */
	public function testAPurposeRefusalCarriesTheRestAnswer(): void {
		$reader = $this->createMock(ReadPurposeRefusalReaderInterface::class);
		$reader->method('getStatusCode')->willReturn(403);
		$reader->method('toResponseBody')->willReturn(['error' => 'purpose required']);

		$refusal = ODataRefusal::purpose($reader);

		$this->assertSame(403, $refusal->status);
		$this->assertSame(['error' => 'purpose required'], $refusal->body);
		$this->assertSame('purpose refused', $refusal->getMessage());
	}//end testAPurposeRefusalCarriesTheRestAnswer()
}//end class
