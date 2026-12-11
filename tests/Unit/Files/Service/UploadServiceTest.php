<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service;

use OCA\OpenRegister\Files\Service\UploadService;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\TestCase;

class UploadServiceTest extends TestCase {
	private UploadService $service;

	protected function setUp(): void {
		$this->service = new UploadService();
	}

	// ── getUploadedJson: missing keys ──

	public function testGetUploadedJsonReturnsErrorWhenNoValidKeys(): void {
		$result = $this->service->getUploadedJson(['random_key' => 'value']);

		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertSame(400, $result->getStatus());
		$this->assertSame(['error' => 'Missing one of these keys in your POST body: file, url or json.'], $result->getData());
	}

	public function testGetUploadedJsonReturnsErrorWhenEmptyData(): void {
		$result = $this->service->getUploadedJson([]);

		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertSame(400, $result->getStatus());
		$this->assertSame(['error' => 'Missing one of these keys in your POST body: file, url or json.'], $result->getData());
	}

	// ── getUploadedJson: internal parameters removed ──

	public function testGetUploadedJsonRemovesInternalParameters(): void {
		$data = [
			'_route' => 'some.route',
			'_page' => 1,
			'json' => ['key' => 'value'],
		];

		$result = $this->service->getUploadedJson($data);

		$this->assertIsArray($result);
		$this->assertSame('value', $result['key']);
	}

	// ── getUploadedJson: json input as array ──

	public function testGetUploadedJsonHandlesArrayInput(): void {
		$data = ['json' => ['name' => 'test', 'age' => 30]];

		$result = $this->service->getUploadedJson($data);

		$this->assertIsArray($result);
		$this->assertSame('test', $result['name']);
		$this->assertSame(30, $result['age']);
	}

	// ── getUploadedJson: json input as string ──

	public function testGetUploadedJsonHandlesJsonString(): void {
		$data = ['json' => '{"name":"test","age":30}'];

		$result = $this->service->getUploadedJson($data);

		$this->assertIsArray($result);
		$this->assertSame('test', $result['name']);
	}

	// ── getUploadedJson: invalid json string ──

	public function testGetUploadedJsonReturnsErrorForInvalidJson(): void {
		$data = ['json' => 'not-valid-json{{{'];

		$result = $this->service->getUploadedJson($data);

		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertSame(400, $result->getStatus());
		$this->assertSame(['error' => 'Failed to decode JSON input.'], $result->getData());
	}

	// ── getUploadedJson: file upload throws ──

	public function testGetUploadedJsonRefusesAFileThatWasNotUploaded(): void {
		// File uploads are read now; a value that is not a successful PHP upload entry is a 400, not an exception.
		$result = $this->service->getUploadedJson(['file' => 'something']);

		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertSame(400, $result->getStatus());
		$this->assertSame(['error' => 'The file must be sent as an uploaded file (multipart/form-data).'], $result->getData());

		$failed = $this->service->getUploadedJson(['file' => ['tmp_name' => '/nonexistent', 'error' => UPLOAD_ERR_PARTIAL]]);
		$this->assertSame(400, $failed->getStatus());
	}

	// ── getUploadedJson: null json ──

	public function testGetUploadedJsonReturnsErrorForNullJson(): void {
		$data = ['json' => null];

		$result = $this->service->getUploadedJson($data);

		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertSame(400, $result->getStatus());
		$this->assertSame(['error' => 'Failed to decode JSON input.'], $result->getData());
	}
}
