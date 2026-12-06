<?php

/**
 * Six refusals not named *Exception that carry the answer they are turned
 * into: the malware-scan and scanner-unavailable upload refusals, the OData
 * refusal, an invalid BPMN schema and the two sync refusals
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Exception
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Exception;

use OCA\OpenRegister\Exception\BpmnSchemaInvalid;
use OCA\OpenRegister\Kernel\Contracts\Core\ReadPurposeRefusalInterface;
use OCA\OpenRegister\Kernel\Contracts\UploadRefusalInterface;
use OCA\OpenRegister\Kernel\Contracts\UploadScanUnavailable;
use OCA\OpenRegister\Search\Service\OData\ODataRefusal;
use OCA\OpenRegister\Service\File\MalwareScanRefusal;
use OCA\OpenRegister\Service\Sync\ResolutionRefused;
use OCA\OpenRegister\Service\Sync\SourceRefused;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Each refusal's status, body and message, tested on the refusal itself
 * rather than through the callers that throw it.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
final class UploadQueryAndSyncRefusalsTest extends TestCase {

	/**
	 * A missing scanner is an upload refusal answered 503, naming the
	 * antivirus app, with its message as the exception's own.
	 *
	 * @return void
	 */
	public function testAMissingScannerIsA503NamingTheApp(): void {
		$refusal = new UploadScanUnavailable();

		$this->assertInstanceOf(UploadRefusalInterface::class, $refusal);
		$this->assertSame(503, $refusal->status());
		$this->assertSame(UploadScanUnavailable::BODY, $refusal->body());
		$this->assertSame('malware-scan-unavailable', $refusal->body()['error']);
		$this->assertSame('files_antivirus', $refusal->body()['app']);
		$this->assertSame($refusal->body()['message'], $refusal->getMessage());
		$this->assertStringContainsString('files_antivirus is installed', $refusal->getMessage());
	}//end testAMissingScannerIsA503NamingTheApp()

	/**
	 * A malware-scan refusal reads the body's message, else its error, else
	 * a fixed sentence, and answers the status and body it was given.
	 *
	 * @return void
	 */
	public function testAMalwareScanRefusalReadsItsBody(): void {
		$withMessage = new MalwareScanRefusal(status: 422, body: ['error' => 'infected', 'message' => 'The file carries a virus.']);
		$withError   = new MalwareScanRefusal(status: 422, body: ['error' => 'infected']);
		$bare        = new MalwareScanRefusal(status: 500, body: []);

		$this->assertInstanceOf(UploadRefusalInterface::class, $withMessage);
		$this->assertSame('The file carries a virus.', $withMessage->getMessage());
		$this->assertSame(422, $withMessage->status());
		$this->assertSame(['error' => 'infected', 'message' => 'The file carries a virus.'], $withMessage->body());
		$this->assertSame('infected', $withError->getMessage());
		$this->assertSame('upload refused by the malware scan', $bare->getMessage());
	}//end testAMalwareScanRefusalReadsItsBody()

	/**
	 * The scan's own "unavailable" refusal is the same 503 and body as a
	 * missing scanner.
	 *
	 * @return void
	 */
	public function testAnUnavailableScanMatchesAMissingScanner(): void {
		$refusal = MalwareScanRefusal::unavailable();

		$this->assertSame(503, $refusal->status());
		$this->assertSame(UploadScanUnavailable::BODY, $refusal->body());
		$this->assertSame(UploadScanUnavailable::BODY['message'], $refusal->getMessage());
	}//end testAnUnavailableScanMatchesAMissingScanner()

	/**
	 * A bad OData request is a 400 and an unknown entity a 404, each body in
	 * the OData error shape.
	 *
	 * @return void
	 */
	public function testODataRefusalsUseTheODataErrorShape(): void {
		$bad      = ODataRefusal::badRequest('Unknown property naam.');
		$notFound = ODataRefusal::notFound();

		$this->assertSame(400, $bad->status);
		$this->assertSame('Unknown property naam.', $bad->getMessage());
		$this->assertSame(['error' => ['code' => 'BadRequest', 'message' => 'Unknown property naam.']], $bad->body);
		$this->assertSame(404, $notFound->status);
		$this->assertSame('Not Found', $notFound->getMessage());
		$this->assertSame(['error' => ['code' => 'NotFound', 'message' => 'Not Found']], $notFound->body);
	}//end testODataRefusalsUseTheODataErrorShape()

	/**
	 * A purpose refusal is passed through with its own status and body.
	 *
	 * @return void
	 */
	public function testAPurposeRefusalIsPassedThrough(): void {
		$purpose = $this->createMock(ReadPurposeRefusalInterface::class);
		$purpose->method('getStatusCode')->willReturn(451);
		$purpose->method('toResponseBody')->willReturn(['error' => 'PURPOSE_REQUIRED']);

		$refusal = ODataRefusal::purpose($purpose);

		$this->assertSame(451, $refusal->status);
		$this->assertSame(['error' => 'PURPOSE_REQUIRED'], $refusal->body);
		$this->assertSame('purpose refused', $refusal->getMessage());
	}//end testAPurposeRefusalIsPassedThrough()

	/**
	 * An invalid BPMN schema is a 422 that names the line and element, and
	 * names neither when not given.
	 *
	 * @return void
	 */
	public function testAnInvalidBpmnSchemaNamesLineAndElement(): void {
		$cause   = new RuntimeException('libxml');
		$refusal = new BpmnSchemaInvalid('Element not allowed.', 12, 'bpmn:task', $cause);
		$bare    = new BpmnSchemaInvalid('Not BPMN.');

		$this->assertSame(422, $refusal->getCode());
		$this->assertSame(12, $refusal->getViolationLine());
		$this->assertSame('bpmn:task', $refusal->getElement());
		$this->assertSame($cause, $refusal->getPrevious());
		$this->assertSame(0, $bare->getViolationLine());
		$this->assertSame('', $bare->getElement());
		$this->assertSame(422, $bare->getCode());
	}//end testAnInvalidBpmnSchemaNamesLineAndElement()

	/**
	 * A refused source names the field; a refused resolution keeps its
	 * status but its body carries the message only.
	 *
	 * @return void
	 */
	public function testSyncRefusalsAnswerTheirBodies(): void {
		$source     = new SourceRefused('location', 'The location is not a URL.');
		$resolution = new ResolutionRefused(409, 'The conflict was already resolved.');

		$this->assertInstanceOf(\InvalidArgumentException::class, $source);
		$this->assertSame(['error' => 'The location is not a URL.', 'field' => 'location'], $source->toArray());
		$this->assertSame(409, $resolution->status);
		$this->assertSame(['error' => 'The conflict was already resolved.'], $resolution->toArray());
	}//end testSyncRefusalsAnswerTheirBodies()
}//end class
