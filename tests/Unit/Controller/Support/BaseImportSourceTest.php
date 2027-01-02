<?php

/**
 * BaseImportSource: where a whole-base import reads from.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use InvalidArgumentException;
use OCA\OpenRegister\Controller\Support\BaseImportSource;
use OCA\OpenRegister\Service\Import\NocoDbConnection;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec exclude refactor: the source handling moved out of ImportPreviewController unchanged, no capability of its own
 */
#[CoversClass(BaseImportSource::class)]
class BaseImportSourceTest extends TestCase {

	/**
	 * A request answering the given parameters and upload.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 * @param array|null           $upload The uploaded `file`.
	 *
	 * @return IRequest
	 */
	private function request(array $params, ?array $upload = null): IRequest {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);
		$request->method('getUploadedFile')->willReturn($upload);

		return $request;
	}//end request()

	public function testAnUploadedFileIsHandedToTheCallbackAndKept(): void {
		$file = (string)tempnam(sys_get_temp_dir(), 'or-base-');
		$source = new BaseImportSource(request: $this->request([], ['tmp_name' => $file]), connection: null);

		$response = $source->with(use: static fn (string $path): JSONResponse => new JSONResponse(data: ['path' => $path]));

		$this->assertSame(['path' => $file], $response->getData());
		$this->assertFileExists($file);
		unlink($file);
	}//end testAnUploadedFileIsHandedToTheCallbackAndKept()

	public function testNothingUploadedAndNoTokenIs400(): void {
		$source = new BaseImportSource(request: $this->request([]), connection: null);

		$response = $source->with(use: static fn (string $path): JSONResponse => new JSONResponse(data: []));

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['error' => 'No file uploaded'], $response->getData());
	}//end testNothingUploadedAndNoTokenIs400()

	public function testATokenWithoutAConnectionIs503(): void {
		$source = new BaseImportSource(request: $this->request(['token' => 't', 'format' => 'nocodb']), connection: null);

		$response = $source->with(use: static fn (string $path): JSONResponse => new JSONResponse(data: []));

		$this->assertSame(503, $response->getStatus());
	}//end testATokenWithoutAConnectionIs503()

	public function testAnExportFetchedOverTheConnectionIsRemovedAfterwards(): void {
		$export = (string)tempnam(sys_get_temp_dir(), 'or-base-');
		$connection = $this->createMock(NocoDbConnection::class);
		$connection->expects($this->once())->method('export')->with('https://nc.example', 'b1', 'tok')->willReturn($export);
		$source = new BaseImportSource(
			request: $this->request(['token' => 'tok', 'format' => 'NocoDB', 'address' => 'https://nc.example', 'baseId' => 'b1']),
			connection: $connection
		);

		$response = $source->with(use: static fn (string $path): JSONResponse => new JSONResponse(data: ['path' => $path]));

		$this->assertSame(['path' => $export], $response->getData());
		$this->assertFileDoesNotExist($export);
	}//end testAnExportFetchedOverTheConnectionIsRemovedAfterwards()

	public function testAnInvalidArgumentFromTheCallbackIs400WithItsReason(): void {
		$file = (string)tempnam(sys_get_temp_dir(), 'or-base-');
		$source = new BaseImportSource(request: $this->request([], ['tmp_name' => $file]), connection: null);

		$response = $source->with(use: static function (string $path): JSONResponse {
			throw new InvalidArgumentException('Unreadable base');
		});

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['error' => 'Unreadable base'], $response->getData());
		unlink($file);
	}//end testAnInvalidArgumentFromTheCallbackIs400WithItsReason()

	public function testTheProposalChangesAreReadFromJsonOrAnArray(): void {
		$this->assertSame(['a' => 1], (new BaseImportSource($this->request(['proposal' => '{"a":1}']), null))->overrides());
		$this->assertSame(['b' => 2], (new BaseImportSource($this->request(['proposal' => ['b' => 2]]), null))->overrides());
		$this->assertNull((new BaseImportSource($this->request(['proposal' => 'not json']), null))->overrides());
		$this->assertSame([], (new BaseImportSource($this->request([]), null))->overrides());
	}//end testTheProposalChangesAreReadFromJsonOrAnArray()

	public function testTheOptionsReadTheFlagsAndThePolicy(): void {
		$options = (new BaseImportSource($this->request(['policy' => 'skip', 'trial' => 'true', 'views' => 'no']), null))->options(overrides: ['x' => 1]);

		$this->assertSame(['x' => 1], $options->overrides);
		$this->assertSame('skip', $options->policy);
		$this->assertTrue($options->trial);
		$this->assertFalse($options->views);
	}//end testTheOptionsReadTheFlagsAndThePolicy()
}//end class
