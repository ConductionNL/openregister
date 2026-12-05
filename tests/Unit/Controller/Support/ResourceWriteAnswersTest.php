<?php

/**
 * ResourceWriteAnswersTest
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
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use Exception;
use OCA\OpenRegister\Controller\Support\ResourceWriteAnswers;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\DB\Exception as DbException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class ResourceWriteAnswersTest extends TestCase {

	public function testAllRequiredFieldsPresentAnswersNull(): void {
		$this->assertNull(ResourceWriteAnswers::missingField(data: ['name' => 'A', 'title' => 'T'], fields: ['name', 'title']));
	}

	public function testTheFirstAbsentOrBlankFieldIsNamed(): void {
		$absent = ResourceWriteAnswers::missingField(data: ['title' => 'T'], fields: ['name', 'title']);
		$blank  = ResourceWriteAnswers::missingField(data: ['name' => 'A', 'title' => "  "], fields: ['name', 'title']);

		$this->assertSame(400, $absent->getStatus());
		$this->assertSame(['error' => 'name is required', 'field' => 'name'], $absent->getData());
		$this->assertSame(['error' => 'title is required', 'field' => 'title'], $blank->getData());
	}

	public function testAMissingIdAnswers404(): void {
		$response = ResourceWriteAnswers::failed(error: new DoesNotExistException('Did expect one result'), noun: 'Source', verb: 'update');

		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['error' => 'Source not found'], $response->getData());
	}

	public function testADatabaseFailureDoesNotLeakItsMessage(): void {
		$direct  = ResourceWriteAnswers::failed(error: new DbException('SQLSTATE[HY000]: Field name'), noun: 'Agent', verb: 'create');
		$wrapped = ResourceWriteAnswers::failed(
			error: new RuntimeException('wrapper', 0, new DbException('SQLSTATE[HY000]')),
			noun: 'Agent',
			verb: 'create'
		);

		$this->assertSame(400, $direct->getStatus());
		$this->assertSame(['error' => 'Failed to create agent'], $direct->getData());
		$this->assertSame(['error' => 'Failed to create agent'], $wrapped->getData());
	}

	public function testAnotherFailureKeepsItsMessageUnlessAskedNot(): void {
		$this->assertSame(
			['error' => 'Failed to update mapping: bad input'],
			ResourceWriteAnswers::failed(error: new Exception('bad input'), noun: 'Mapping', verb: 'update')->getData()
		);
		$this->assertSame(
			['error' => 'Failed to delete mapping'],
			ResourceWriteAnswers::failed(error: new Exception('bad input'), noun: 'Mapping', verb: 'delete', withDetail: false)->getData()
		);
	}
}//end class
