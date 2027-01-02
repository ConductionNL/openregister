<?php

/**
 * OpenRegister base import source
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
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

namespace OCA\OpenRegister\Controller\Support;

use Closure;
use InvalidArgumentException;
use OCA\OpenRegister\Service\Import\BaseImportOptions;
use OCA\OpenRegister\Service\Import\NocoDbConnection;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Where a whole-base import reads its data from: the uploaded file, or an export
 * fetched over a base connection, which is removed again once the caller is done.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class BaseImportSource {
	/**
	 * Bundle the request and the connection.
	 *
	 * @param IRequest             $request    The request naming the file or the connection.
	 * @param NocoDbConnection|null $connection Reads a base over its connection, null where not wired.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function __construct(
		private readonly IRequest $request,
		private readonly ?NocoDbConnection $connection,
	) {
	}//end __construct()

	/**
	 * Run a callback on the path of the source file, and clean the file up afterwards.
	 *
	 * @param Closure $use Takes the source path, returns the response.
	 *
	 * @return JSONResponse The callback's response, or the refusal.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function with(Closure $use): JSONResponse {
		$source = null;
		try {
			$source = $this->resolve();
			if ($source instanceof JSONResponse) {
				return $source;
			}

			return $use($source['path']);
		} catch (InvalidArgumentException $exception) {
			return new JSONResponse(data: ['error' => $exception->getMessage()], statusCode: 400);
		} finally {
			$this->forget(source: $source);
		}
	}//end with()

	/**
	 * The administrator's changes to the proposal, from the `proposal` parameter.
	 *
	 * @return array<mixed>|null The changes, or null when they are not valid JSON.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#REQ-IPC-006
	 */
	public function overrides(): ?array {
		$overrides = $this->request->getParam('proposal', []);
		if (is_string($overrides) === true) {
			$overrides = json_decode($overrides, true);
		}

		if (is_array($overrides) === false) {
			return null;
		}

		return $overrides;
	}//end overrides()

	/**
	 * The options of a confirmed whole-base import.
	 *
	 * @param array<mixed> $overrides The administrator's changes to the proposal.
	 *
	 * @return BaseImportOptions The options.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#REQ-IPC-006
	 */
	public function options(array $overrides): BaseImportOptions {
		return new BaseImportOptions(
			overrides: $overrides,
			policy: $this->request->getParam('policy'),
			trial: filter_var($this->request->getParam('trial', false), FILTER_VALIDATE_BOOLEAN),
			views: filter_var($this->request->getParam('views', false), FILTER_VALIDATE_BOOLEAN)
		);
	}//end options()

	/**
	 * The source of this request: the uploaded file, else the base's connection.
	 *
	 * @return array{path: string, temporary: bool}|JSONResponse The source, or the refusal.
	 */
	private function resolve(): array|JSONResponse {
		$uploadedFile = $this->request->getUploadedFile('file');
		if ($uploadedFile !== null && ($uploadedFile['tmp_name'] ?? '') !== '') {
			return ['path' => (string)$uploadedFile['tmp_name'], 'temporary' => false];
		}

		$token = (string)$this->request->getParam('token', '');
		if ($token === '' || strtolower((string)$this->request->getParam('format', '')) !== 'nocodb') {
			return new JSONResponse(data: ['error' => 'No file uploaded'], statusCode: 400);
		}

		if ($this->connection === null) {
			return new JSONResponse(data: ['error' => 'Reading a base over its connection is not available'], statusCode: 503);
		}

		$path = $this->connection->export(
			address: (string)$this->request->getParam('address', ''),
			baseId: (string)$this->request->getParam('baseId', ''),
			token: $token
		);

		return ['path' => $path, 'temporary' => true];
	}//end resolve()

	/**
	 * Remove a source file that was fetched for this request.
	 *
	 * @param array{path: string, temporary: bool}|JSONResponse|null $source The source, or what came instead.
	 *
	 * @return void
	 */
	private function forget(array|JSONResponse|null $source): void {
		if (is_array($source) === true && $source['temporary'] === true && is_file($source['path']) === true) {
			unlink($source['path']);
		}
	}//end forget()
}//end class
