<?php

/**
 * The DMN interchange endpoints' remaining answers: a table that cannot be
 * written as DMN, a key with no safe file name, a store refusal, an
 * ambiguous key on import, a named decision and a request with no document.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/decision-table-dmn-interchange/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use Exception;
use OCA\OpenRegister\Controller\DecisionTableInterchangeController;
use OCA\OpenRegister\Service\Dmn\DecisionTableStore;
use OCA\OpenRegister\Service\Dmn\DecisionTableValidator;
use OCA\OpenRegister\Service\Dmn\Interchange\DmnExport;
use OCA\OpenRegister\Service\Dmn\Interchange\DmnImport;
use OCA\OpenRegister\Tests\Support\FunctionShadow;
use OCA\OpenRegister\Tests\Unit\Service\Dmn\DecisionTableStoreTest;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

/**
 * Edges of DecisionTableInterchangeController.
 */
#[CoversClass(\OCA\OpenRegister\Controller\DecisionTableInterchangeController::class)]
#[UsesClass(\OCA\OpenRegister\Service\Dmn\DecisionTableColumns::class)]
#[UsesClass(\OCA\OpenRegister\Service\Dmn\DecisionTableEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Dmn\DecisionTableValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Dmn\Interchange\DmnDecisionChoice::class)]
#[UsesClass(\OCA\OpenRegister\Service\Dmn\Interchange\DmnElements::class)]
#[UsesClass(\OCA\OpenRegister\Service\Dmn\Interchange\DmnExport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Dmn\Interchange\DmnImport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Dmn\Interchange\DmnImportColumns::class)]
#[UsesClass(\OCA\OpenRegister\Service\Dmn\Interchange\DmnMappingReport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Dmn\Interchange\DmnRoundTripCopy::class)]
#[UsesClass(\OCA\OpenRegister\Service\Dmn\TableValidationRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Dmn\UnaryTestEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Dmn\UnaryTestValue::class)]
#[UsesClass(\OCA\OpenRegister\Service\Dmn\Interchange\DmnTableWriter::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Dmn\Interchange\DmnRuleDraft::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Dmn\Interchange\FeelLiterals::class)]
class DecisionTableInterchangeControllerEdgesTest extends TestCase {

	/**
	 * The table store double.
	 *
	 * @var DecisionTableStore&MockObject
	 */
	private DecisionTableStore&MockObject $tables;

	/**
	 * The request parameters.
	 *
	 * @var array<string, mixed>
	 */
	private array $params = [];

	/**
	 * The uploaded `file` entry, null for none.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $upload = null;

	/**
	 * A fresh store double.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->tables = $this->createMock(DecisionTableStore::class);
	}//end setUp()

	/**
	 * Drop the function overrides.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
	}//end tearDown()

	/**
	 * The controller over the real exporter and importer.
	 *
	 * @return DecisionTableInterchangeController The controller.
	 */
	private function controller(): DecisionTableInterchangeController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(fn (string $key, mixed $default = null): mixed => $this->params[$key] ?? $default);
		$request->method('getUploadedFile')->willReturnCallback(fn (): ?array => $this->upload);

		return new DecisionTableInterchangeController(
			request: $request,
			tables: $this->tables,
			import: new DmnImport(validator: new DecisionTableValidator(), export: new DmnExport())
		);
	}//end controller()

	/**
	 * A table whose contents cannot be encoded answers 500 with the reason.
	 *
	 * @return void
	 */
	public function testATableThatCannotBeWrittenAnswers500(): void {
		$table          = DecisionTableStoreTest::shippingTable();
		$table['title'] = "bad \xB1 bytes";
		$this->tables->method('findReadable')->willReturn($table);

		$response = $this->controller()->exportDmn('u-1');

		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		$this->assertStringStartsWith('The table could not be written as DMN: ', $response->getData()['error']);
	}//end testATableThatCannotBeWrittenAnswers500()

	/**
	 * A key with nothing file-safe in it downloads as decision-table.dmn.
	 *
	 * @return void
	 */
	public function testAKeyWithNothingSafeFallsBackToAGenericName(): void {
		$table        = DecisionTableStoreTest::shippingTable();
		$table['key'] = '***';
		$this->tables->method('findReadable')->willReturn($table);

		$disposition = (string)$this->controller()->exportDmn('u-1')->getHeaders()['Content-Disposition'];

		$this->assertStringContainsString('decision-table.dmn', $disposition);
	}//end testAKeyWithNothingSafeFallsBackToAGenericName()

	/**
	 * A store refusal that is not an authorisation failure answers 422 with the report.
	 *
	 * @return void
	 */
	public function testAStoreRefusalAnswers422(): void {
		$this->params = ['xml' => (new DmnExport())->export(table: DecisionTableStoreTest::shippingTable())];
		$this->tables->method('findReadable')->willReturn(null);
		$this->tables->method('createAsCaller')->willThrowException(new Exception('register is read-only'));

		$response = $this->controller()->importDmn();

		$this->assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $response->getStatus());
		$this->assertSame('register is read-only', $response->getData()['error']);
		$this->assertArrayHasKey('report', $response->getData());
	}//end testAStoreRefusalAnswers422()

	/**
	 * A key already ambiguous among readable tables is taken: 409.
	 *
	 * @return void
	 */
	public function testAnAmbiguousExistingKeyAnswers409(): void {
		$this->params = ['xml' => (new DmnExport())->export(table: DecisionTableStoreTest::shippingTable())];
		$this->tables->method('findReadable')->willThrowException(new UnexpectedValueException('two tables'));
		$this->tables->expects($this->never())->method('createAsCaller');

		$response = $this->controller()->importDmn();

		$this->assertSame(Http::STATUS_CONFLICT, $response->getStatus());
		$this->assertStringContainsString('"parcel-carrier" already exists', $response->getData()['error']);
	}//end testAnAmbiguousExistingKeyAnswers409()

	/**
	 * A named decision the file does not hold is refused, nothing stored.
	 *
	 * @return void
	 */
	public function testANamedDecisionIsPassedToTheImport(): void {
		$this->params = ['xml' => (new DmnExport())->export(table: DecisionTableStoreTest::shippingTable()), 'decision' => 'no-such-decision'];
		$this->tables->expects($this->never())->method('createAsCaller');

		$response = $this->controller()->importDmn();

		$this->assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $response->getStatus());
		$this->assertNotSame([], $response->getData()['report']->refusals());
	}//end testANamedDecisionIsPassedToTheImport()

	/**
	 * No xml parameter and no upload: the (empty) raw body is read and refused.
	 *
	 * @return void
	 */
	public function testNoDocumentAnswers422(): void {
		$this->params = ['decision' => '  '];
		$this->tables->expects($this->never())->method('createAsCaller');

		$response = $this->controller()->importDmn();

		$this->assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $response->getStatus());
		$this->assertSame('The DMN file was not imported.', $response->getData()['error']);
	}//end testNoDocumentAnswers422()

	/**
	 * Without an xml parameter an uploaded file is read: its decision's key is the one checked for a clash.
	 *
	 * @return void
	 */
	public function testAnUploadedFileIsTheDocument(): void {
		$path = tempnam(sys_get_temp_dir(), 'dmn');
		file_put_contents($path, (new DmnExport())->export(table: DecisionTableStoreTest::shippingTable()));
		$this->upload = ['tmp_name' => $path, 'name' => 'shipping.dmn'];
		$checked      = [];
		FunctionShadow::override(
			'is_uploaded_file',
			static function (array $args) use (&$checked): bool {
				$checked[] = $args[0];
				return true;
			}
		);
		$this->tables->method('findReadable')->willThrowException(new UnexpectedValueException('two tables'));
		$this->tables->expects($this->never())->method('createAsCaller');

		try {
			$response = $this->controller()->importDmn();
		} finally {
			unlink($path);
		}

		$this->assertSame([$path], $checked);
		$this->assertSame(Http::STATUS_CONFLICT, $response->getStatus());
		$this->assertStringContainsString('"parcel-carrier" already exists', $response->getData()['error']);
	}//end testAnUploadedFileIsTheDocument()

	/**
	 * An upload that is not a real HTTP upload is ignored: the (empty) raw body is read instead.
	 *
	 * @return void
	 */
	public function testAFileThatWasNotUploadedIsIgnored(): void {
		$path = tempnam(sys_get_temp_dir(), 'dmn');
		file_put_contents($path, (new DmnExport())->export(table: DecisionTableStoreTest::shippingTable()));
		$this->upload = ['tmp_name' => $path, 'name' => 'shipping.dmn'];
		$this->tables->expects($this->never())->method('findReadable');

		try {
			$response = $this->controller()->importDmn();
		} finally {
			unlink($path);
		}

		$this->assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $response->getStatus());
		$this->assertSame('The DMN file was not imported.', $response->getData()['error']);
	}//end testAFileThatWasNotUploadedIsIgnored()
}//end class
