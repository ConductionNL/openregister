<?php

/**
 * The DMN export endpoint: 404 for a table the caller cannot read, 409 for an
 * ambiguous key, otherwise the table as a `.dmn` download.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/decision-table-dmn-interchange/specs/decision-table-dmn-interchange/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\DecisionTableInterchangeController;
use OCA\OpenRegister\Service\Dmn\DecisionTableStore;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Service\Dmn\DecisionTableValidator;
use OCA\OpenRegister\Service\Dmn\Interchange\DmnExport;
use OCA\OpenRegister\Service\Dmn\Interchange\DmnImport;
use OCA\OpenRegister\Tests\Unit\Service\Dmn\DecisionTableStoreTest;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

/**
 * Tests for DecisionTableInterchangeController.
 */
class DecisionTableInterchangeControllerTest extends TestCase {
	private DecisionTableStore $tables;

	/** @var array<string, mixed> */
	private array $params = [];

	protected function setUp(): void {
		$this->tables = $this->createMock(DecisionTableStore::class);
	}

	private function controller(): DecisionTableInterchangeController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(fn (string $key, mixed $default = null): mixed => $this->params[$key] ?? $default);

		return new DecisionTableInterchangeController(
			request: $request,
			tables: $this->tables,
			export: new DmnExport(),
			import: new DmnImport(validator: new DecisionTableValidator(), export: new DmnExport())
		);
	}

	private function exported(): string {
		return (new DmnExport())->export(table: DecisionTableStoreTest::shippingTable());
	}

	public function testAnImportedFileIsStoredAsTheCaller(): void {
		$this->params = ['xml' => $this->exported()];
		$this->tables->method('findReadable')->willReturn(null);
		$this->tables->expects($this->once())->method('createAsCaller')->with(DecisionTableStoreTest::shippingTable())->willReturn('u-9');

		$response = $this->controller()->importDmn();

		self::assertSame(Http::STATUS_CREATED, $response->getStatus());
		self::assertSame('u-9', $response->getData()['uuid']);
		self::assertSame(DecisionTableStoreTest::shippingTable(), $response->getData()['table']);
	}

	public function testARefusedFileStoresNothingAndReturnsTheReport(): void {
		$this->params = ['xml' => str_replace('hitPolicy="FIRST"', 'hitPolicy="COLLECT" aggregation="SUM"', $this->exported())];
		$this->tables->expects($this->never())->method('createAsCaller');

		$response = $this->controller()->importDmn();

		self::assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $response->getStatus());
		self::assertSame('decisionTable@aggregation', $response->getData()['report']->refusals()[0]['element']);
	}

	public function testAKeyThatIsTakenAnswers409(): void {
		$this->params = ['xml' => $this->exported()];
		$this->tables->method('findReadable')->with('parcel-carrier')->willReturn(DecisionTableStoreTest::shippingTable());
		$this->tables->expects($this->never())->method('createAsCaller');

		self::assertSame(Http::STATUS_CONFLICT, $this->controller()->importDmn()->getStatus());
	}

	public function testACallerTheRegisterRefusesAnswers403(): void {
		$this->params = ['xml' => $this->exported()];
		$this->tables->method('findReadable')->willReturn(null);
		$this->tables->method('createAsCaller')->willThrowException(new NotAuthorizedException('no create right'));

		self::assertSame(Http::STATUS_FORBIDDEN, $this->controller()->importDmn()->getStatus());
	}

	public function testATableTheCallerCannotReadAnswers404(): void {
		$this->tables->expects($this->once())->method('findReadable')->with('secret')->willReturn(null);

		self::assertSame(Http::STATUS_NOT_FOUND, $this->controller()->exportDmn('secret')->getStatus());
	}

	public function testTwoReadableTablesWithOneKeyAnswer409(): void {
		$this->tables->method('findReadable')->willThrowException(new UnexpectedValueException('More than one decision table has the key'));

		self::assertSame(Http::STATUS_CONFLICT, $this->controller()->exportDmn('parcel-carrier')->getStatus());
	}

	public function testAReadableTableDownloadsAsDmnNamedByItsKey(): void {
		$this->tables->method('findReadable')->willReturn(DecisionTableStoreTest::shippingTable());

		$response = $this->controller()->exportDmn('u-1');

		self::assertInstanceOf(DataDownloadResponse::class, $response);
		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertStringContainsString('parcel-carrier.dmn', (string)$response->getHeaders()['Content-Disposition']);
		self::assertSame('application/xml', $response->getHeaders()['Content-Type']);
		self::assertStringContainsString('hitPolicy="FIRST"', $response->render());
		self::assertStringContainsString('https://www.omg.org/spec/DMN/20191111/MODEL/', $response->render());
	}

	public function testAKeyIsMadeSafeForAFileName(): void {
		$table        = DecisionTableStoreTest::shippingTable();
		$table['key'] = '../../etc passwd';
		$this->tables->method('findReadable')->willReturn($table);

		$disposition = (string)$this->controller()->exportDmn('u-1')->getHeaders()['Content-Disposition'];

		self::assertStringNotContainsString('/', $disposition);
		self::assertStringContainsString('..-..-etc-passwd.dmn', $disposition);
	}
}
