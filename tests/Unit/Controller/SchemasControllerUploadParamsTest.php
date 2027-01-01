<?php

/**
 * SchemasController hands a multipart file part to the upload service as `file`.
 *
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\SchemasController;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversClass(\OCA\OpenRegister\Controller\SchemasController::class)]
class SchemasControllerUploadParamsTest extends TestCase {

	public function testAFilePartJoinsTheParametersAsFile(): void {
		$entry = ['name' => 's.json', 'type' => 'application/json', 'tmp_name' => '/tmp/phpabc', 'error' => 0, 'size' => 2];

		$this->assertSame(
			['url' => 'x', 'file' => $entry],
			$this->uploadParams(params: ['url' => 'x'], file: $entry)
		);
	}

	public function testWithoutAFilePartTheParametersStayAsSent(): void {
		$this->assertSame(['json' => '{}'], $this->uploadParams(params: ['json' => '{}'], file: null));
		$this->assertSame(['json' => '{}'], $this->uploadParams(params: ['json' => '{}'], file: ['name' => 'x', 'tmp_name' => '', 'error' => 4]));
	}

	/**
	 * @param array<string, mixed>      $params The request parameters.
	 * @param array<string, mixed>|null $file   The uploaded file entry.
	 *
	 * @return array<string, mixed>
	 */
	private function uploadParams(array $params, ?array $file): array {
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn($params);
		$request->method('getUploadedFile')->with('file')->willReturn($file);

		$reflection = new ReflectionClass(SchemasController::class);
		$controller = $reflection->newInstanceWithoutConstructor();
		$reflection->getProperty('request')->setValue($controller, $request);

		return $reflection->getMethod('uploadParams')->invoke($controller);
	}
}//end class
