<?php

/**
 * GraphTransferGaps refuses a transfer that reaches an unpoliced schema or a foreign object it would move.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Organisation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Organisation;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Organisation\GraphTransferGaps;
use OCA\OpenRegister\Service\Organisation\ObjectGraphTransfer;
use OCA\OpenRegister\Service\Organisation\ObjectGraphTransferRefusal;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(GraphTransferGaps::class)]
#[UsesClass(ObjectEntity::class)]
#[UsesClass(ObjectGraphTransferRefusal::class)]
class GraphTransferGapsTest extends TestCase {

	private function object(string $uuid, string $schema, string $organisation): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setSchema($schema);
		$object->setOrganisation($organisation);

		return $object;
	}

	public function testASchemaWithoutAPolicyIsNamedOnceEvenWhenSeveralObjectsReachIt(): void {
		$gaps = new GraphTransferGaps(
			reached: [$this->object('a', '10', 'org-a'), $this->object('b', '11', 'org-a'), $this->object('c', '11', 'org-a')],
			policies: ['10' => ObjectGraphTransfer::POLICY_MOVE],
			source: 'org-a'
		);

		try {
			$gaps->refuse();
			$this->fail('an unpoliced schema must refuse the transfer');
		} catch (ObjectGraphTransferRefusal $e) {
			$this->assertSame(400, $e->getCode());
			$this->assertSame('Name a policy (move, copy or drop) for the schemas the transfer reaches: 11', $e->getMessage());
		}
	}

	public function testAnObjectOfAnotherOrganisationCannotBeMovedButMayBeCopiedOrDropped(): void {
		$foreign = $this->object('f-1', '10', 'org-b');
		$move = new GraphTransferGaps(reached: [$foreign, $this->object('own', '10', 'org-a')], policies: ['10' => ObjectGraphTransfer::POLICY_MOVE], source: 'org-a');

		try {
			$move->refuse();
			$this->fail('moving a foreign object must be refused');
		} catch (ObjectGraphTransferRefusal $e) {
			$this->assertSame(400, $e->getCode());
			$this->assertStringEndsWith('copy or drop them: f-1', $e->getMessage());
		}

		foreach ([ObjectGraphTransfer::POLICY_COPY, ObjectGraphTransfer::POLICY_DROP] as $policy) {
			(new GraphTransferGaps(reached: [$foreign], policies: ['10' => $policy], source: 'org-a'))->refuse();
		}

		$this->addToAssertionCount(1);
	}

	public function testAGraphWithEverySchemaPolicedAndNothingForeignIsAccepted(): void {
		(new GraphTransferGaps(reached: [$this->object('a', '10', 'org-a')], policies: ['10' => ObjectGraphTransfer::POLICY_MOVE], source: 'org-a'))->refuse();
		(new GraphTransferGaps(reached: [], policies: [], source: 'org-a'))->refuse();

		$this->addToAssertionCount(1);
	}
}
