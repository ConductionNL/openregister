<?php

/**
 * GraphTransferRequest and its port bundles: what a graph transfer is asked to do and runs through.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Organisation;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\OrganisationMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditEntryWriterInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Organisation\GraphTransferJournal;
use OCA\OpenRegister\Service\Organisation\GraphTransferPorts;
use OCA\OpenRegister\Service\Organisation\GraphTransferRequest;
use OCA\OpenRegister\Service\Relation\RelationGraphServiceInterface;
use OCP\IDBConnection;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/several-legal-entities-in-one-instance/specs/saas-multi-tenant/spec.md#requirement-an-object-graph-moves-between-organisations-under-a-per-type-policy-req-sle-002
 */
#[CoversClass(GraphTransferRequest::class)]
#[CoversClass(GraphTransferPorts::class)]
#[CoversClass(GraphTransferJournal::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Relation\GraphExportOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\BulkBatchDefaults::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\BulkSaveOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\ObjectSelection::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\SearchOptions::class)]
class GraphTransferRequestTest extends TestCase {

	/**
	 * A request keeps what it was given and follows the relations one level by default.
	 *
	 * @return void
	 */
	public function testARequestKeepsItsValuesAndDefaultsToDepthOne(): void {
		$root    = new ObjectEntity();
		$request = new GraphTransferRequest(root: $root, target: 'org-b', policies: ['10' => 'move']);

		$this->assertSame($root, $request->root);
		$this->assertSame('org-b', $request->target);
		$this->assertSame(['10' => 'move'], $request->policies);
		$this->assertSame(1, $request->depth);
		$this->assertSame(3, (new GraphTransferRequest(root: $root, target: 'org-b', policies: [], depth: 3))->depth);
	}//end testARequestKeepsItsValuesAndDefaultsToDepthOne()

	/**
	 * The bundles hand out exactly the services they were built with.
	 *
	 * @return void
	 */
	public function testTheBundlesHandOutTheirServices(): void {
		$objects       = $this->createMock(ObjectOperationsInterface::class);
		$graphs        = $this->createMock(RelationGraphServiceInterface::class);
		$organisations = $this->createMock(OrganisationMapperInterface::class);
		$schemas       = $this->createMock(SchemaMapperInterface::class);
		$ports         = new GraphTransferPorts(objects: $objects, graphs: $graphs, organisations: $organisations, schemas: $schemas);
		$this->assertSame([$objects, $graphs, $organisations, $schemas], [$ports->objects, $ports->graphs, $ports->organisations, $ports->schemas]);

		$audit   = $this->createMock(AuditEntryWriterInterface::class);
		$db      = $this->createMock(IDBConnection::class);
		$session = $this->createMock(IUserSession::class);
		$journal = new GraphTransferJournal(audit: $audit, db: $db, userSession: $session);
		$this->assertSame([$audit, $db, $session], [$journal->audit, $journal->db, $journal->userSession]);
	}//end testTheBundlesHandOutTheirServices()
}//end class
