<?php

/**
 * The error answers of a failed object files download.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Controller\Support;

use Exception;
use OCA\OpenRegister\Files\Controller\Support\ObjectDownloadFailure;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * ObjectDownloadFailure maps a failure to 404, 409 or 500.
 */
class ObjectDownloadFailureTest extends TestCase {

	/**
	 * An unknown object is a 404.
	 *
	 * @return void
	 */
	public function testAnUnknownObjectIs404(): void {
		$response = (new ObjectDownloadFailure())->answer(exception: new DoesNotExistException('gone'), id: 'obj-1');

		$this->assertSame(expected: 404, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Object not found'], actual: $response->getData());
	}//end testAnUnknownObjectIs404()

	/**
	 * An identifier that matches more than one object is a 409 that names it.
	 *
	 * @return void
	 */
	public function testAnAmbiguousIdentifierIs409NamingIt(): void {
		$response = (new ObjectDownloadFailure())->answer(exception: new MultipleObjectsReturnedException('two'), id: 'hello-world');

		$this->assertSame(expected: 409, actual: $response->getStatus());
		$this->assertSame(
			expected: [
				'message' => 'Identifier "hello-world" matches more than one object in this register and schema',
				'error'   => 'ambiguous-identifier',
			],
			actual: $response->getData()
		);
	}//end testAnAmbiguousIdentifierIs409NamingIt()

	/**
	 * Any other failure is a 500 that does not leak its message.
	 *
	 * @return void
	 */
	public function testAnyOtherFailureIs500WithoutItsMessage(): void {
		foreach ([new Exception('db down'), new RuntimeException('Failed to read ZIP file content')] as $failure) {
			$response = (new ObjectDownloadFailure())->answer(exception: $failure, id: 'obj-1');

			$this->assertSame(expected: 500, actual: $response->getStatus());
			$this->assertSame(expected: ['error' => 'Internal server error'], actual: $response->getData());
		}
	}//end testAnyOtherFailureIs500WithoutItsMessage()
}//end class
