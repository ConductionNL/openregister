<?php

/**
 * ContentSearchGuards: the defaults and the organisation the probes run for.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\ContentSearchGuards;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The guards default to RBAC and multitenancy on, and keep both when the organisation is set.
 */
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(ContentSearchGuards::class)]
class ContentSearchGuardsTest extends TestCase {

	public function testTheGuardsAreOnByDefault(): void {
		$guards = new ContentSearchGuards();

		$this->assertSame([true, true, null], [$guards->rbac, $guards->multitenancy, $guards->activeOrgUuid]);
	}

	public function testSettingTheOrganisationKeepsTheFlags(): void {
		$guards = (new ContentSearchGuards(rbac: false, multitenancy: true))->forOrganisation(activeOrgUuid: 'org-1');

		$this->assertSame([false, true, 'org-1'], [$guards->rbac, $guards->multitenancy, $guards->activeOrgUuid]);
	}
}
