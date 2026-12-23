<?php

/**
 * Unit test for the source-update route (L1.8).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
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

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\SchemaSourceUpdateController;
use OCA\OpenRegister\Exception\SchemaImportException;
use OCA\OpenRegister\Service\SchemaImport\Check\SourceUpdateCheck;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;

/**
 * The route answers the check, 404 for an unknown schema and the error model of a failed fetch or import.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
 */
class SchemaSourceUpdateControllerTest extends TestCase {

	/**
	 * The controller over a check that answers or throws.
	 *
	 * @param array<string, mixed>|\Throwable $outcome The result or the failure.
	 *
	 * @return SchemaSourceUpdateController The controller.
	 */
	private function controller(array|\Throwable $outcome): SchemaSourceUpdateController {
		$check = $this->createMock(SourceUpdateCheck::class);
		if ($outcome instanceof \Throwable) {
			$check->method('checkById')->willThrowException($outcome);
		} else {
			$check->method('checkById')->willReturn($outcome);
		}

		return new SchemaSourceUpdateController($this->createMock(IRequest::class), $check);
	}//end controller()

	/**
	 * The check result, the not-found answer and the error models.
	 *
	 * @return void
	 */
	public function testItAnswersTheCheckOrTheErrorModel(): void {
		$ok = $this->controller(['classification' => 'safe'])->show(5);
		$this->assertSame(200, $ok->getStatus());
		$this->assertSame(['classification' => 'safe'], $ok->getData());

		$this->assertSame(404, $this->controller(new DoesNotExistException('x'))->show(5)->getStatus());

		$fetch = $this->controller(new SchemaFetchException(['errorCode' => 'provider_unreachable', 'httpStatus' => 502, 'message' => 'Unreachable.']))->show(5);
		$this->assertSame([502, 'provider_unreachable'], [$fetch->getStatus(), $fetch->getData()['error']]);

		$import = $this->controller(new SchemaImportException('No provider.', 422))->show(5);
		$this->assertSame([422, 'source_update_failed'], [$import->getStatus(), $import->getData()['error']]);
	}//end testItAnswersTheCheckOrTheErrorModel()
}//end class
