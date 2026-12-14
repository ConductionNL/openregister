<?php

/**
 * Drafts take no part in RESTRICT, CASCADE or SET_NULL (#4709).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Object\ReferentialIntegrityService;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The citing objects an integrity walk acts on leave drafts and deleted objects out.
 *
 * The magic-table path leaves drafts out in its SQL (pinned by
 * ReferentialIntegrityReferencingGoldenTest); this pins the entity path the key
 * lookup and the broad relation search go through.
 */
class ReferentialIntegrityDraftsTest extends TestCase {

	/**
	 * A draft citing an object neither blocks its delete nor is reached by it.
	 *
	 * @return void
	 */
	public function testDraftsAndDeletedObjectsAreNotLive(): void {
		$live = $this->entity('live', null, null);
		$draft = $this->entity('draft', ObjectEntity::STATUS_DRAFT, null);
		$deleted = $this->entity('deleted', null, ['deleted' => '2026-12-08T10:00:00+00:00']);
		$submitted = $this->entity('submitted', 'active', null);

		$method = new ReflectionMethod(ReferentialIntegrityService::class, 'liveObjects');
		$result = $method->invoke(null, [$live, $draft, $deleted, $submitted]);

		$this->assertSame(['live', 'submitted'], array_map(static fn (ObjectEntity $o): string => (string)$o->getUuid(), $result));
	}//end testDraftsAndDeletedObjectsAreNotLive()

	/**
	 * An object with the given uuid, status and deletion.
	 *
	 * @param string     $uuid    The uuid.
	 * @param string|null $status  The lifecycle status.
	 * @param array|null $deleted The deletion record.
	 *
	 * @return ObjectEntity The object.
	 */
	private function entity(string $uuid, ?string $status, ?array $deleted): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setStatus($status);
		$object->setDeleted($deleted);

		return $object;
	}//end entity()
}//end class
