<?php

/**
 * Destruction list review test
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/retention-management/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\Support\DestructionListReview;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\RetentionServiceInterface;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

final class DestructionListReviewTest extends TestCase {
	public function testARejectionNeedsAReason(): void {
		$response = $this->review()->rejectionRefusal(listObject: $this->list('in_review'), reason: '');

		$this->assertSame(400, $response?->getStatus());
	}//end testARejectionNeedsAReason()

	public function testAListThatIsNotUnderReviewCannotBeRejected(): void {
		$response = $this->review()->rejectionRefusal(listObject: $this->list('approved'), reason: 'wrong list');

		$this->assertSame(409, $response?->getStatus());
	}//end testAListThatIsNotUnderReviewCannotBeRejected()

	public function testAListUnderReviewWithAReasonMayBeRejected(): void {
		$this->assertNull($this->review()->rejectionRefusal(listObject: $this->list('awaiting_second_approval'), reason: 'wrong list'));
	}//end testAListUnderReviewWithAReasonMayBeRejected()

	public function testDualApprovalIsRequiredWhenAnySchemaAsksForIt(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturnCallback(
			fn (int $id): Schema => $this->schema(archive: ['requireDualApproval' => ($id === 2)])
		);
		$review = $this->review(schemas: $schemas);

		$this->assertTrue($review->requiresDualApproval(listData: ['objects' => [['schema' => 1], ['schema' => 2]]]));
		$this->assertFalse($review->requiresDualApproval(listData: ['objects' => [['schema' => 1], ['uuid' => 'no-schema']]]));
	}//end testDualApprovalIsRequiredWhenAnySchemaAsksForIt()

	public function testAnUnreadableSchemaDoesNotRequireDualApproval(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willThrowException(new RuntimeException('gone'));

		$this->assertFalse($this->review(schemas: $schemas)->requiresDualApproval(listData: ['objects' => [['schema' => 3]]]));
	}//end testAnUnreadableSchemaDoesNotRequireDualApproval()

	public function testWithoutASessionUserTheApproverIsUnknown(): void {
		$this->assertSame('unknown', $this->review()->currentUserId());
	}//end testWithoutASessionUserTheApproverIsUnknown()

	private function list(string $status): ObjectEntity {
		$list = new ObjectEntity();
		$list->setObject(['status' => $status, 'objects' => []]);

		return $list;
	}//end list()

	private function schema(array $archive): Schema {
		$schema = new Schema();
		$schema->setArchive($archive);

		return $schema;
	}//end schema()

	private function review(?SchemaMapperInterface $schemas = null): DestructionListReview {
		return new DestructionListReview(
			objectMapper: $this->createMock(MagicMapperInterface::class),
			retentionService: $this->createMock(RetentionServiceInterface::class),
			schemaMapper: ($schemas ?? $this->createMock(SchemaMapperInterface::class)),
			userSession: $this->createMock(IUserSession::class),
			logger: $this->createMock(LoggerInterface::class)
		);
	}//end review()
}//end class
