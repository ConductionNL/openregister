<?php

/**
 * The acting-agent frame: nesting, closing on throw, refusing an empty id.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Audit
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/ai-mcp/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

use InvalidArgumentException;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Service\Audit\ActingAgentAttribution;
use OCA\OpenRegister\Service\Audit\ActingAgentContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Audit\ActingAgentContext::class)]
#[CoversClass(\OCA\OpenRegister\Service\Audit\ActingAgentAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class ActingAgentContextTest extends TestCase {

	public function testFramesNestAndCloseInOrder(): void {
		$context = new ActingAgentContext();
		$this->assertNull($context->current());

		$seen = $context->run('outer', function () use ($context): array {
			$inner = $context->run('inner', fn (): ?string => (new ActingAgentContext())->current());
			return [$inner, $context->current()];
		});

		$this->assertSame(['inner', 'outer'], $seen);
		$this->assertNull($context->current());
	}//end testFramesNestAndCloseInOrder()

	public function testAThrowingOperationStillClosesTheFrame(): void {
		$context = new ActingAgentContext();
		try {
			$context->run('agent-1', static function (): void {
				throw new RuntimeException('tool failed');
			});
			$this->fail('The exception must pass through.');
		} catch (RuntimeException $e) {
			$this->assertSame('tool failed', $e->getMessage());
		}

		$this->assertNull($context->current());
	}//end testAThrowingOperationStillClosesTheFrame()

	public function testAnEmptyAgentIdIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		(new ActingAgentContext())->run('  ', static fn () => null);
	}//end testAnEmptyAgentIdIsRefused()

	public function testTheAttributionMergesIntoTheSummary(): void {
		$row = new AuditTrail();
		$row->setResultSummary(['organisationContext' => 'org-a']);

		(new ActingAgentContext())->run('agent-2', static fn () => (new ActingAgentAttribution())->apply(auditTrail: $row));

		$this->assertSame(['organisationContext' => 'org-a', 'agentId' => 'agent-2'], $row->getResultSummary());

		$untouched = new AuditTrail();
		(new ActingAgentAttribution())->apply(auditTrail: $untouched);
		$this->assertNull($untouched->getResultSummary());
	}//end testTheAttributionMergesIntoTheSummary()
}//end class
