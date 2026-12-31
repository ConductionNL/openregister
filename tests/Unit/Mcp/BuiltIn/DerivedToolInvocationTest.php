<?php

/**
 * Unit tests for DerivedToolInvocation.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/ai-mcp/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Mcp\BuiltIn;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\ToolInvocation;
use OCA\OpenRegister\Mcp\BuiltIn\DerivedToolCall;
use OCA\OpenRegister\Mcp\BuiltIn\DerivedToolInvocation;
use OCA\OpenRegister\Mcp\BuiltIn\SchemaDerivedToolServices;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Every call of a derived tool writes exactly one audit record, on success and on failure.
 *
 */
#[CoversClass(\OCA\OpenRegister\Mcp\BuiltIn\DerivedToolInvocation::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\BuiltIn\DerivedToolCall::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\BuiltIn\SchemaDerivedToolServices::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\AuditedObject::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\ToolInvocation::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Mcp\BuiltIn\AuditedInvocation::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Mcp\BuiltIn\DerivedToolArguments::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Mcp\BuiltIn\DerivedToolVerbs::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Mcp\BuiltIn\ToolAuditTarget::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Mcp\BuiltIn\ToolInvocationAudit::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Mcp\BuiltIn\ToolInvocationDigest::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Mcp\BuiltIn\ToolInvocationOutcome::class)]
class DerivedToolInvocationTest extends TestCase {

	/**
	 * The mocked object facade.
	 *
	 * @var ObjectService&MockObject
	 */
	private $objectService;

	/**
	 * The mocked audit-trail writer.
	 *
	 * @var AuditTrailMapper&MockObject
	 */
	private $auditTrailMapper;

	/**
	 * The mocked logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private $logger;

	/**
	 * Build the mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->objectService = $this->createMock(ObjectService::class);
		$this->auditTrailMapper = $this->createMock(AuditTrailMapper::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * The invocation under test.
	 *
	 * @return DerivedToolInvocation The invocation.
	 */
	private function invocation(): DerivedToolInvocation {
		return new DerivedToolInvocation(
			services: new SchemaDerivedToolServices(
				objectService: $this->objectService,
				auditTrailMapper: $this->auditTrailMapper,
				logger: $this->logger
			)
		);
	}//end invocation()

	/**
	 * A delete call on schema 7 in register 3.
	 *
	 * @return DerivedToolCall The call.
	 */
	private function deleteCall(): DerivedToolCall {
		$schema = new Schema();
		$schema->setId(7);
		$schema->setSlug('lead');
		$register = new Register();
		$register->setId(3);

		return new DerivedToolCall(schema: $schema, register: $register, arguments: ['id' => 'uuid-9'], verb: 'delete');
	}//end deleteCall()

	/**
	 * A successful call returns the verb's result and writes one record about the target.
	 *
	 * @return void
	 */
	public function testASuccessfulCallIsAuditedOnceAndReturnsTheResult(): void {
		$this->objectService->method('deleteObject')->willReturn(true);

		$recorded = [];
		$this->auditTrailMapper->expects($this->once())
			->method('recordToolInvocation')
			->willReturnCallback(function (ToolInvocation $invocation) use (&$recorded): AuditTrail {
				$recorded = [
					$invocation->toolId,
					$invocation->about->register,
					$invocation->about->schema,
					$invocation->resultSummary['isError'],
				];
				return new AuditTrail();
			});

		$result = $this->invocation()->run(toolId: 'pipelinq.lead.delete', call: $this->deleteCall());

		$this->assertSame(['deleted' => true, 'id' => 'uuid-9'], $result);
		$this->assertSame(['pipelinq.lead.delete', 3, 7, false], $recorded);
	}//end testASuccessfulCallIsAuditedOnceAndReturnsTheResult()

	/**
	 * A failing call writes one error record and rethrows the failure.
	 *
	 * @return void
	 */
	public function testAFailingCallIsAuditedAsAnErrorAndRethrown(): void {
		$this->objectService->method('deleteObject')->willThrowException(new RuntimeException('not allowed'));

		$isError = null;
		$this->auditTrailMapper->expects($this->once())
			->method('recordToolInvocation')
			->willReturnCallback(function (ToolInvocation $invocation) use (&$isError): AuditTrail {
				$isError = $invocation->resultSummary['isError'];
				return new AuditTrail();
			});

		try {
			$this->invocation()->run(toolId: 'pipelinq.lead.delete', call: $this->deleteCall());
			$this->fail('The failure should be rethrown.');
		} catch (RuntimeException $e) {
			$this->assertSame('not allowed', $e->getMessage());
		}

		$this->assertTrue($isError);
	}//end testAFailingCallIsAuditedAsAnErrorAndRethrown()

	/**
	 * A failing audit write is logged under the provider's source name and does not hide the result.
	 *
	 * @return void
	 */
	public function testAFailingAuditWriteIsLoggedUnderTheProviderSource(): void {
		$this->objectService->method('deleteObject')->willReturn(true);
		$this->auditTrailMapper->method('recordToolInvocation')->willThrowException(new RuntimeException('db down'));
		$this->logger->expects($this->once())
			->method('error')
			->with($this->stringContains('[SchemaDerivedToolProvider]'), $this->anything());

		$result = $this->invocation()->run(toolId: 'pipelinq.lead.delete', call: $this->deleteCall());

		$this->assertSame(['deleted' => true, 'id' => 'uuid-9'], $result);
	}//end testAFailingAuditWriteIsLoggedUnderTheProviderSource()
}//end class
