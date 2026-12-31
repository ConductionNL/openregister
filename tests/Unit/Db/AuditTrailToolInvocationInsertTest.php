<?php

/**
 * An MCP tool invocation writes its audit row into the real table.
 *
 * `recordToolInvocation()` never set `changed`, and
 * `openregister_audit_trails.changed` is NOT NULL (Version1Date20241020231700).
 * QBMapper inserts only the fields a setter touched, so the column reached the
 * database as NULL and PostgreSQL refused every attribute tool's audit row
 * (#4279). A mocked query builder accepts any row; this test inserts through
 * the table the app's own migrations create, which enforces NOT NULL.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Kernel\Contracts\Core\ToolInvocation;
use OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

#[CoversClass(\OCA\OpenRegister\Db\AuditTrailMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditFlowAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\PurposeAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\TokenAttribution::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Service\OrganisationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\OrganisationContextAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionElevationScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\ActingAgentAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\ActingAgentContext::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\AuditedObject::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\ToolInvocation::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\AuditCategory::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditRowAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditTrailCollaborators::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditTrailAttributionFactories::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditTrailContainerReads::class)]
class AuditTrailToolInvocationInsertTest extends TestCase {

	private MigratedSqliteDatabase $database;

	private AuditTrailMapper $mapper;

	protected function setUp(): void {
		$this->database = new MigratedSqliteDatabase($this, ['openregister_audit_trails']);

		$this->mapper = new AuditTrailMapper(
			db: $this->database->idbConnection(),
			services: new AuditTrailMapperServices(container: $this->createMock(ContainerInterface::class), logger: new NullLogger(), userSession: $this->createMock(IUserSession::class), request: $this->createMock(IRequest::class))
		);
	}//end setUp()

	/**
	 * A tool invocation inserts a row, with an empty change set.
	 */
	public function testAToolInvocationIsWrittenToTheAuditTable(): void {
		$entry = $this->mapper->recordToolInvocation(
			invocation: new ToolInvocation(toolId: 'keepiq.listEntries', paramsDigest: hash('sha256', '{}'), resultSummary: ['count' => 3])
		);

		$rows = $this->database->connection()->fetchAllAssociative(
			'SELECT action, tool_id, changed, "user" FROM openregister_audit_trails WHERE id = ?',
			[$entry->getId()]
		);

		$this->assertCount(1, $rows);
		$this->assertSame('mcp.listEntries', $rows[0]['action']);
		$this->assertSame('keepiq.listEntries', $rows[0]['tool_id']);
		$this->assertSame([], json_decode((string) $rows[0]['changed'], true));
		$this->assertSame('system', $rows[0]['user']);
	}//end testAToolInvocationIsWrittenToTheAuditTable()

	/**
	 * A row written inside an organisation context names the organisation in its sealed summary.
	 */
	public function testARowInsideAnOrganisationContextNamesTheOrganisation(): void {
		$entry = (new \OCA\OpenRegister\Service\OrganisationContext())->run(
			'org-a',
			fn () => $this->mapper->recordToolInvocation(
				invocation: new ToolInvocation(toolId: 'keepiq.listEntries', paramsDigest: hash('sha256', '{}'), resultSummary: ['count' => 3])
			)
		);

		$rows = $this->database->connection()->fetchAllAssociative(
			'SELECT result_summary FROM openregister_audit_trails WHERE id = ?',
			[$entry->getId()]
		);

		$this->assertSame(['count' => 3, 'organisationContext' => 'org-a'], json_decode((string) $rows[0]['result_summary'], true));
	}//end testARowInsideAnOrganisationContextNamesTheOrganisation()
	/**
	 * A tool call made for an agent names the agent in its sealed summary; the user stays the signed-in user.
	 */
	public function testARowInsideAnActingAgentFrameNamesTheAgent(): void {
		$context = new \OCA\OpenRegister\Service\Audit\ActingAgentContext();
		$entry   = $context->run(
			'agent-7',
			fn () => $this->mapper->recordToolInvocation(
				invocation: new ToolInvocation(toolId: 'shillinq.receipt.book', paramsDigest: hash('sha256', '{}'), resultSummary: ['id' => 'r-1'])
			)
		);

		$rows = $this->database->connection()->fetchAllAssociative(
			'SELECT result_summary, "user" FROM openregister_audit_trails WHERE id = ?',
			[$entry->getId()]
		);

		$this->assertSame(['id' => 'r-1', 'agentId' => 'agent-7'], json_decode((string) $rows[0]['result_summary'], true));
		$this->assertSame('system', $rows[0]['user']);
		$this->assertNull($context->current());
	}//end testARowInsideAnActingAgentFrameNamesTheAgent()

	/**
	 * Outside a frame no agent is stamped.
	 */
	public function testARowOutsideAFrameNamesNoAgent(): void {
		$entry = $this->mapper->recordToolInvocation(
			invocation: new ToolInvocation(toolId: 'keepiq.listEntries', paramsDigest: hash('sha256', '{}'), resultSummary: ['count' => 1])
		);

		$rows = $this->database->connection()->fetchAllAssociative(
			'SELECT result_summary FROM openregister_audit_trails WHERE id = ?',
			[$entry->getId()]
		);

		$this->assertSame(['count' => 1], json_decode((string) $rows[0]['result_summary'], true));
	}//end testARowOutsideAFrameNamesNoAgent()
}//end class
