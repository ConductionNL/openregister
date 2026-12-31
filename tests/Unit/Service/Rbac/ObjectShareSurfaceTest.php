<?php

/**
 * The object share surface exposes its optional grant collaborators from one grouped bundle.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/object-ownership/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFolderLookupInterface;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Service\Rbac\GrantAcceptance;
use OCA\OpenRegister\Service\Rbac\GrantHolderCeiling;
use OCA\OpenRegister\Service\Rbac\ObjectShareGrantParts;
use OCA\OpenRegister\Service\Rbac\ObjectShareReader;
use OCA\OpenRegister\Service\Rbac\ObjectShareSurface;
use OCA\OpenRegister\Service\Rbac\SharerFolderAccess;
use OCA\OpenRegister\Service\Rbac\ShareTimeWriter;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\Share\IManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use Psr\Log\NullLogger;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Rbac\ObjectShareSurface::class)]
#[CoversClass(\OCA\OpenRegister\Service\Rbac\ObjectShareGrantParts::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\GrantHolderCeiling::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\GrantAcceptance::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class ObjectShareSurfaceTest extends TestCase {

	public function testWithoutGrantPartsEveryOptionalCollaboratorIsNull(): void {
		$folders = $this->createStub(ObjectFolderLookupInterface::class);
		$manager = $this->createStub(IManager::class);
		$access  = $this->createStub(SharerFolderAccess::class);

		$surface = new ObjectShareSurface(folders: $folders, shareManager: $manager, sharerAccess: $access);

		$this->assertSame($folders, $surface->folders);
		$this->assertSame($manager, $surface->shareManager);
		$this->assertSame($access, $surface->sharerAccess);
		$this->assertNull($surface->shareReader);
		$this->assertNull($surface->shareTimes);
		$this->assertNull($surface->holderCeiling);
		$this->assertNull($surface->acceptance);
	}//end testWithoutGrantPartsEveryOptionalCollaboratorIsNull()

	public function testTheGrantPartsLandOnTheSurface(): void {
		$reader     = $this->createStub(ObjectShareReader::class);
		$times      = $this->createStub(ShareTimeWriter::class);
		$ceiling    = new GrantHolderCeiling(schemas: $this->createStub(SchemaMapperInterface::class), permissions: $this->createStub(PermissionHandlerInterface::class));
		$acceptance = new GrantAcceptance($this->createStub(IManager::class), $this->createStub(IConfig::class), $this->createStub(IGroupManager::class), new NullLogger());

		$surface = new ObjectShareSurface(
			folders: $this->createStub(ObjectFolderLookupInterface::class),
			shareManager: $this->createStub(IManager::class),
			sharerAccess: $this->createStub(SharerFolderAccess::class),
			grants: new ObjectShareGrantParts(shareReader: $reader, shareTimes: $times, holderCeiling: $ceiling, acceptance: $acceptance)
		);

		$this->assertSame($reader, $surface->shareReader);
		$this->assertSame($times, $surface->shareTimes);
		$this->assertSame($ceiling, $surface->holderCeiling);
		$this->assertSame($acceptance, $surface->acceptance);
	}//end testTheGrantPartsLandOnTheSurface()
}//end class
