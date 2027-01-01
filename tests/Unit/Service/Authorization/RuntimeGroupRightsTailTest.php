<?php

/**
 * Tail tests for RuntimeGroupRights and DeclaredGroupRights: stored or shipped
 * owner maps that are not maps.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Authorization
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
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-rules-an-app-projects-at-runtime-are-declared-rights-req-rpg-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Authorization;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Authorization\DeclaredGroupRights;
use OCA\OpenRegister\Service\Authorization\RbacGroupCollector;
use OCA\OpenRegister\Service\Authorization\RuntimeGroupRights;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * An owner map that is not a map contributes nothing; the other kind still reads.
 */
#[CoversClass(RuntimeGroupRights::class)]
#[CoversClass(DeclaredGroupRights::class)]
#[UsesClass(RbacGroupCollector::class)]
final class RuntimeGroupRightsTailTest extends TestCase {

	/**
	 * A stored value whose `schemas` is not a map skips that kind and still reads the registers.
	 *
	 * @return void
	 */
	public function testAStoredKindThatIsNotAMapIsSkipped(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn(
			json_encode(['schemas' => 'broken', 'registers' => ['dossiq' => ['read' => ['team-a']]]])
		);
		$runtime = new RuntimeGroupRights($config, new DeclaredGroupRights(new RbacGroupCollector()));

		$this->assertSame(
			['schemas' => [], 'registers' => ['dossiq' => ['read' => ['team-a']]]],
			$runtime->forApp('dossiq')
		);
	}//end testAStoredKindThatIsNotAMapIsSkipped()

	/**
	 * A document whose `components.schemas` is not a map declares no schema rights.
	 *
	 * @return void
	 */
	public function testADocumentWhoseSchemasAreNotAMapDeclaresNoSchemaRights(): void {
		$rights = (new DeclaredGroupRights(new RbacGroupCollector()))->fromDocument(
			['components' => ['schemas' => 'broken', 'registers' => [['slug' => 'Dossiq', 'authorization' => ['read' => ['team-a']]]]]]
		);

		$this->assertSame(['schemas' => [], 'registers' => ['dossiq' => ['read' => ['team-a']]]], $rights);
	}//end testADocumentWhoseSchemasAreNotAMapDeclaresNoSchemaRights()
}//end class
