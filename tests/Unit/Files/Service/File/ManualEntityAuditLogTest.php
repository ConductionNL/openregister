<?php

/**
 * Unit tests for ManualEntityAuditLog.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Db\GdprEntity;
use OCA\OpenRegister\Files\Service\File\ManualEntityAuditLog;
use OCA\OpenRegister\Files\Service\File\ManualEntityRequest;
use OCA\OpenRegister\Files\Service\File\ManualEntityResult;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditRowInsertInterface;
use OCP\IUser;
use PHPUnit\Framework\TestCase;

class ManualEntityAuditLogTest extends TestCase {
	/** @var list<AuditTrail> */
	private array $rows = [];

	private function log(): ManualEntityAuditLog {
		$mapper = $this->createMock(AuditRowInsertInterface::class);
		$mapper->method('insert')->willReturnCallback(function (AuditTrail $row): AuditTrail {
			$this->rows[] = $row;
			return $row;
		});
		return new ManualEntityAuditLog(auditTrailMapper: $mapper);
	}

	private function written(bool $new): ManualEntityResult {
		$entity = new GdprEntity();
		$entity->setId(5);
		$entity->setCategory('personal');
		$relation = new EntityRelation();
		$relation->setId(9);
		return new ManualEntityResult(entity: $entity, entityWasNew: $new, relations: [$relation], matchesSkipped: 2);
	}

	private function request(): ManualEntityRequest {
		$actor = $this->createMock(IUser::class);
		$actor->method('getUID')->willReturn('alice');
		return new ManualEntityRequest(fileId: 7, value: 'Jan', type: 'PERSON', actor: $actor);
	}

	public function testANewEntityGetsACreateRowBeforeTheBatchRow(): void {
		$this->log()->record(request: $this->request(), result: $this->written(new: true));

		$this->assertCount(2, $this->rows);
		$this->assertSame('entity_create', $this->rows[0]->getAction());
		$this->assertSame(5, $this->rows[0]->getChanged()['subjectId']);
		$this->assertSame('personal', $this->rows[0]->getChanged()['fields']['category']);
		$this->assertSame('entity_relations_batch_create', $this->rows[1]->getAction());
		$this->assertSame('alice', $this->rows[1]->getUser());
		$this->assertSame($this->rows[0]->getCreated(), $this->rows[1]->getCreated());
	}

	public function testAReusedEntityGetsOnlyTheBatchRowWithItsCounts(): void {
		$this->log()->record(request: $this->request(), result: $this->written(new: false));

		$this->assertCount(1, $this->rows);
		$fields = $this->rows[0]->getChanged()['fields'];
		$this->assertSame(3, $fields['matchCount']);
		$this->assertSame(2, $fields['matchesSkipped']);
		$this->assertSame([9], $fields['relationIds']);
		$this->assertSame(7, $this->rows[0]->getChanged()['subjectId']);
	}
}
