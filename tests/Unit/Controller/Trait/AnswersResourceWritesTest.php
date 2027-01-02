<?php

/**
 * AnswersResourceWritesTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Trait
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Trait;

use Exception;
use OCA\OpenRegister\Controller\Support\ResourceWrite;
use OCA\OpenRegister\Controller\Trait\AnswersResourceWrites;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;
use OCP\DB\Exception as DbException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

class AnswersResourceWritesTest extends TestCase {

	/**
	 * A host exposing the trait's private answers.
	 *
	 * @return object
	 */
	private function host(): object {
		return new class {
			use AnswersResourceWrites;

			public function missing(array $data, array $fields): ?JSONResponse {
				return $this->missingField(data: $data, fields: $fields);
			}

			public function failed(Throwable $error, string $noun, string $verb): JSONResponse {
				return $this->writeFailed(error: $error, write: new ResourceWrite(noun: $noun, verb: $verb));
			}

			public function failedQuietly(Throwable $error, string $noun, string $verb): JSONResponse {
				return $this->writeFailedWithoutDetail(error: $error, write: new ResourceWrite(noun: $noun, verb: $verb));
			}
		};
	}//end host()

	public function testAllRequiredFieldsPresentAnswersNull(): void {
		$this->assertNull($this->host()->missing(['name' => 'A', 'title' => 'T'], ['name', 'title']));
	}

	public function testTheFirstAbsentOrBlankFieldIsNamed(): void {
		$absent = $this->host()->missing(['title' => 'T'], ['name', 'title']);
		$blank  = $this->host()->missing(['name' => 'A', 'title' => '  '], ['name', 'title']);

		$this->assertSame(400, $absent->getStatus());
		$this->assertSame(['error' => 'name is required', 'field' => 'name'], $absent->getData());
		$this->assertSame(['error' => 'title is required', 'field' => 'title'], $blank->getData());
	}

	public function testAMissingIdAnswers404(): void {
		$response = $this->host()->failed(new DoesNotExistException('Did expect one result'), 'Agent', 'update');

		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['error' => 'Agent not found'], $response->getData());
		$this->assertSame(404, $this->host()->failedQuietly(new DoesNotExistException('x'), 'Agent', 'delete')->getStatus());
	}

	public function testADatabaseFailureDoesNotLeakItsMessage(): void {
		$direct  = $this->host()->failed(new DbException('SQLSTATE[HY000]: Field name'), 'Agent', 'create');
		$wrapped = $this->host()->failed(new RuntimeException('wrapper', 0, new DbException('SQLSTATE[HY000]')), 'Agent', 'create');

		$this->assertSame(400, $direct->getStatus());
		$this->assertSame(['error' => 'Failed to create agent'], $direct->getData());
		$this->assertSame(['error' => 'Failed to create agent'], $wrapped->getData());
	}

	public function testAnotherFailureKeepsItsMessageUnlessAskedNot(): void {
		$this->assertSame(
			['error' => 'Failed to update mapping: bad input'],
			$this->host()->failed(new Exception('bad input'), 'Mapping', 'update')->getData()
		);
		$this->assertSame(
			['error' => 'Failed to delete mapping'],
			$this->host()->failedQuietly(new Exception('bad input'), 'Mapping', 'delete')->getData()
		);
	}
}//end class
