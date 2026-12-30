<?php

/**
 * An object write's audit row carries the processing activity it resolves to, and the
 * plain-argument tool-call entry point writes a tool row.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/verwerkingsregister-api/spec.md
 * @spec openspec/specs/agent-tool-governance/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\AuditTrail\AuditedChange;
use OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Verwerkingsactiviteit;
use OCA\OpenRegister\Db\VerwerkingsactiviteitMapper;
use OCA\OpenRegister\Service\WriteCause;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use OCP\IDBConnection;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

#[CoversClass(\OCA\OpenRegister\Db\AuditTrailMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Verwerkingsactiviteit::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditFlowAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrailPayloadHelper::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\PurposeAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\TokenAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\WriteCause::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\OrganisationContextAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\OrganisationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionElevationScope::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditedChange::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\ToolInvocation::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\AuditedObject::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditRowAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditTrailCollaborators::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditTrailAttributionFactories::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditTrailContainerReads::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\ActingAgentAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\ActingAgentContext::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\AuditCategory::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditedChangeDetails::class)]
final class AuditTrailMapperAttributionTailTest extends TestCase {

	/**
	 * Start from an empty ambient cause stack.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		(new WriteCause())->reset();
	}//end setUp()

	/**
	 * And leave nothing behind.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		(new WriteCause())->reset();
		parent::tearDown();
	}//end tearDown()

	/**
	 * A per-action processing activity that resolves is stamped on the object's audit row.
	 *
	 * @return void
	 */
	public function testAResolvedProcessingActivityIsStampedOnTheRow(): void {
		$trail = $this->buildFor(override: 'pa-ref', known: ['pa-ref' => 'activity-uuid-1']);

		$this->assertSame('activity-uuid-1', $trail->getProcessingActivityId());
	}//end testAResolvedProcessingActivityIsStampedOnTheRow()

	/**
	 * An override that resolves to nothing leaves the row's processing activity unset.
	 *
	 * @return void
	 */
	public function testAnUnresolvedProcessingActivityLeavesTheRowUntagged(): void {
		$trail = $this->buildFor(override: 'pa-missing', known: []);

		$this->assertNull($trail->getProcessingActivityId());
	}//end testAnUnresolvedProcessingActivityLeavesTheRowUntagged()

	/**
	 * recordToolCall() writes one tool row through the real audit table.
	 *
	 * @return void
	 */
	public function testRecordToolCallWritesAToolRow(): void {
		$database = new MigratedSqliteDatabase($this, ['openregister_audit_trails']);
		$mapper   = new AuditTrailMapper(
			db: $database->idbConnection(),
			services: new AuditTrailMapperServices(container: $this->createMock(ContainerInterface::class), logger: new NullLogger(), userSession: $this->createMock(IUserSession::class), request: $this->createMock(IRequest::class))
		);

		$mapper->recordToolCall(toolId: 'keepiq.listEntries', paramsDigest: hash('sha256', '{"q":1}'), resultSummary: ['refused' => true]);

		$rows = $database->connection()->fetchAllAssociative('SELECT action, tool_id, params_digest, result_summary FROM openregister_audit_trails');
		$this->assertCount(1, $rows);
		$this->assertSame('mcp.listEntries', $rows[0]['action']);
		$this->assertSame('keepiq.listEntries', $rows[0]['tool_id']);
		$this->assertSame(hash('sha256', '{"q":1}'), $rows[0]['params_digest']);
		$this->assertSame(['refused' => true], json_decode((string)$rows[0]['result_summary'], true));
	}//end testRecordToolCallWritesAToolRow()

	/**
	 * Build the audit row of an update to an object that names a processing-activity override.
	 *
	 * @param string                $override The object's per-action processing-activity reference.
	 * @param array<string, string> $known    Reference to activity uuid, for the references that resolve.
	 *
	 * @return \OCA\OpenRegister\Db\AuditTrail
	 */
	private function buildFor(string $override, array $known): \OCA\OpenRegister\Db\AuditTrail {
		$vrw = $this->createMock(VerwerkingsactiviteitMapper::class);
		$vrw->method('resolveReference')->willReturnCallback(
			static function (string $reference) use ($known): ?Verwerkingsactiviteit {
				if (array_key_exists($reference, $known) === false) {
					return null;
				}

				$activity = new Verwerkingsactiviteit();
				$activity->setUuid($known[$reference]);
				return $activity;
			}
		);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($vrw): object {
				if ($id === VerwerkingsactiviteitMapper::class) {
					return $vrw;
				}

				throw new \RuntimeException('not registered: ' . $id);
			}
		);

		$mapper = new AuditTrailMapper(
			$this->createMock(IDBConnection::class),
			new AuditTrailMapperServices($container, $this->createMock(LoggerInterface::class), $this->createMock(IUserSession::class), $this->createMock(IRequest::class))
		);

		$old = $this->object(status: 'open', override: $override);
		$new = $this->object(status: 'closed', override: $override);

		return $mapper->buildEntry(change: new AuditedChange(old: $old, new: $new));
	}//end buildFor()

	/**
	 * A stored object.
	 *
	 * @param string $status   Its status.
	 * @param string $override Its per-action processing-activity reference.
	 *
	 * @return ObjectEntity
	 */
	private function object(string $status, string $override): ObjectEntity {
		$object = new ObjectEntity();
		$object->setId(7);
		$object->setUuid('u-7');
		$object->setRegister('1');
		$object->setSchema('2');
		$object->setObject(['status' => $status]);
		$object->setProcessingActivityId($override);

		return $object;
	}//end object()
}//end class
