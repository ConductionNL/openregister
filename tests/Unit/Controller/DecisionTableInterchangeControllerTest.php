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
use OCA\OpenRegister\Service\Dmn\Interchange\DmnExport;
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

	protected function setUp(): void {
		$this->tables = $this->createMock(DecisionTableStore::class);
	}

	private function controller(): DecisionTableInterchangeController {
		return new DecisionTableInterchangeController(
			request: $this->createMock(IRequest::class),
			tables: $this->tables,
			export: new DmnExport()
		);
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
