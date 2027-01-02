<?php

/**
 * CascadeRoot unit tests.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category  Test
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\CascadeDeleteOrigin;
use OCA\OpenRegister\Service\Object\CascadeRoot;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A cascade root carries its uuid and schema slug into the origin built on it.
 */
#[CoversClass(CascadeRoot::class)]
#[UsesClass(CascadeDeleteOrigin::class)]
final class CascadeRootTest extends TestCase {

	/**
	 * The root keeps the uuid and schema slug it was given.
	 *
	 * @return void
	 */
	public function testKeepsItsUuidAndSchemaSlug(): void {
		$root = new CascadeRoot(uuid: 'root-1', schemaSlug: 'person');

		$this->assertSame('root-1', $root->uuid);
		$this->assertSame('person', $root->schemaSlug);
	}//end testKeepsItsUuidAndSchemaSlug()

	/**
	 * An origin built on a root names it as the cascade source and trigger
	 * schema, in its properties and in the audit context of a target.
	 *
	 * @return void
	 */
	public function testAnOriginReadsTheRootItWasBuiltOn(): void {
		$origin = new CascadeDeleteOrigin(userId: 'admin', root: new CascadeRoot(uuid: 'root-2', schemaSlug: null), organisationId: 'org-1');

		$this->assertSame('root-2', $origin->cascadeSource);
		$this->assertNull($origin->triggerSchemaSlug);
		$this->assertSame('admin', $origin->userId);
		$this->assertSame('org-1', $origin->organisationId);
		$this->assertSame(
			['triggerObject' => 'root-2', 'triggerSchema' => null, 'action_type' => 'referential_integrity.cascade_delete', 'property' => 'owner'],
			$origin->auditContext(target: ['property' => 'owner'])
		);
	}//end testAnOriginReadsTheRootItWasBuiltOn()
}//end class
