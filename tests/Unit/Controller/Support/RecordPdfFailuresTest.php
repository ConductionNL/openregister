<?php

/**
 * Unit tests for how RecordPdfRefusals answers a failed PDF export.
 *
 * Pins the answer a record PDF export gives for each failure: 404 for a missing
 * register, schema or record, 501 with the office-server body, and a logged 500
 * with a fixed message for anything else; plus the 404 and 401 answers.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\RecordPdfRefusals;
use OCA\OpenRegister\Exception\OfficeServerRequiredException;
use OCA\OpenRegister\Exception\RegisterNotFoundException;
use OCA\OpenRegister\Exception\SchemaNotInRegisterException;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Pins the answers of a failed record PDF export.
 */
final class RecordPdfFailuresTest extends TestCase {

	/**
	 * A missing register, schema or record answers 404 without logging.
	 *
	 * @param Throwable $error The failure.
	 *
	 * @return void
	 */
	#[DataProvider('missing')]
	public function testAMissingThingIsNotFound(Throwable $error): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->never())->method('error');

		$response = (new RecordPdfRefusals(logger: $logger))->forFailure(error: $error);

		$this->assertSame(expected: 404, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Record not found'], actual: $response->getData());
	}//end testAMissingThingIsNotFound()

	/**
	 * Failures that mean something is missing.
	 *
	 * @return array<string,array{Throwable}>
	 */
	public static function missing(): array {
		return [
			'register'    => [new RegisterNotFoundException(registerSlugOrId: 'zaken')],
			'schema'      => [new SchemaNotInRegisterException(schemaSlug: 'zaak', registerId: 1)],
			'record'      => [new DoesNotExistException('no row')],
		];
	}//end missing()

	/**
	 * Without an office server the answer is 501 with the exception's own body.
	 *
	 * @return void
	 */
	public function testNoOfficeServerIsNotImplemented(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->never())->method('error');
		$error = new OfficeServerRequiredException();

		$response = (new RecordPdfRefusals(logger: $logger))->forFailure(error: $error);

		$this->assertSame(expected: 501, actual: $response->getStatus());
		$this->assertSame(expected: $error->toResponseData(), actual: $response->getData());
	}//end testNoOfficeServerIsNotImplemented()

	/**
	 * Any other failure is logged with the exception and answers 500 without its message.
	 *
	 * @return void
	 */
	public function testAnyOtherFailureIsLoggedAndHidden(): void {
		$error  = new RuntimeException('secret path /var/data');
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('error')
			->with('[RecordPdfController] Record PDF export failed', ['exception' => $error]);

		$response = (new RecordPdfRefusals(logger: $logger))->forFailure(error: $error);

		$this->assertSame(expected: 500, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'The record could not be exported.'], actual: $response->getData());
	}//end testAnyOtherFailureIsLoggedAndHidden()

	/**
	 * The plain not-found and unauthenticated answers.
	 *
	 * @return void
	 */
	public function testNotFoundAndUnauthenticated(): void {
		$failures = new RecordPdfRefusals(logger: $this->createMock(originalClassName: LoggerInterface::class));

		$this->assertSame(expected: 404, actual: $failures->notFound()->getStatus());
		$this->assertSame(expected: ['error' => 'Record not found'], actual: $failures->notFound()->getData());
		$this->assertSame(expected: 401, actual: $failures->notAuthenticated()->getStatus());
		$this->assertSame(expected: ['error' => 'Not authenticated'], actual: $failures->notAuthenticated()->getData());
	}//end testNotFoundAndUnauthenticated()
}//end class
