<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for methods no test named: OwnershipSources::systemOwner (the
 * configured system user, else the default), LinkedEntityLookup::magicColumn,
 * StateConditionSite::withLabel, ArchivalDecisionSources::firstText (first
 * non-blank text over the paths in order, trimmed) and
 * DeletionCandidate::schemaAsCarried.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Archival\ArchivalDecisionSources;
use OCA\OpenRegister\Service\Archival\DeletionCandidate;
use OCA\OpenRegister\Service\LinkedEntityLookup;
use OCA\OpenRegister\Service\Lifecycle\StateConditionSite;
use OCA\OpenRegister\Service\Rbac\ObjectLookup;
use OCA\OpenRegister\Service\Rbac\OwnershipSources;
use OCA\OpenRegister\Service\Rbac\PrincipalDirectory;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Rbac\OwnershipSources::class)]
#[CoversClass(\OCA\OpenRegister\Service\LinkedEntityLookup::class)]
#[CoversClass(\OCA\OpenRegister\Service\Lifecycle\StateConditionSite::class)]
#[CoversClass(\OCA\OpenRegister\Service\Archival\ArchivalDecisionSources::class)]
#[CoversClass(\OCA\OpenRegister\Service\Archival\DeletionCandidate::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\ArchivalText::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ObjectLookup::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\PrincipalDirectory::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
final class SiteAndSourceObjectsTest extends TestCase {

	private function sources(?IAppConfig $appConfig): OwnershipSources {
		return new OwnershipSources(
			new PrincipalDirectory($this->createMock(IUserManager::class), $this->createMock(IGroupManager::class)),
			new ObjectLookup(
				$this->createMock(MagicMapperInterface::class),
				$this->createMock(RegisterMapperInterface::class),
				$this->createMock(SchemaMapperInterface::class)
			),
			$appConfig
		);
	}

	public function testSystemOwner(): void {
		$this->assertSame('__system__', $this->sources(null)->systemOwner());

		$blank = $this->createMock(IAppConfig::class);
		$blank->method('getValueString')->with('openregister', 'systemUserId', '')->willReturn('');
		$this->assertSame('__system__', $this->sources($blank)->systemOwner());

		$configured = $this->createMock(IAppConfig::class);
		$configured->method('getValueString')->with('openregister', 'systemUserId', '')->willReturn('svc-register');
		$this->assertSame('svc-register', $this->sources($configured)->systemOwner());
	}

	public function testMagicColumn(): void {
		$this->assertSame('_contact', (new LinkedEntityLookup('contact', 'c1'))->magicColumn());
		$this->assertSame('_', (new LinkedEntityLookup('', 'c1'))->magicColumn());
	}

	public function testWithLabelKeepsStateAndProperties(): void {
		$site = new StateConditionSite('open', 'entry', ['status', 'owner']);
		$labelled = $site->withLabel('exit');

		$this->assertSame(['open', 'exit', ['status', 'owner']], [$labelled->state, $labelled->label, $labelled->properties]);
		$this->assertSame('entry', $site->label);
	}

	public function testFirstTextTakesTheFirstNonBlankPathInOrder(): void {
		$sources = new ArchivalDecisionSources(
			['category' => '  ', 'term' => ' P10Y '],
			['category' => 'B1'],
			['category' => ['not text']],
			['category' => 'declared', 'term' => 'P5Y']
		);

		$this->assertSame('P10Y', $sources->firstText('retention.term', 'declared.term'));
		$this->assertSame('B1', $sources->firstText('retention.category', 'annotation.category', 'tmlo.category', 'declared.category'));
		$this->assertSame('declared', $sources->firstText('declared.category', 'tmlo.category'));
		$this->assertNull($sources->firstText('retention.category', 'annotation.category', 'tmlo.missing'));
		$this->assertNull($sources->firstText());
	}

	public function testSchemaAsCarried(): void {
		$this->assertSame('12', (new DeletionCandidate('u', 12, 3, 'delete'))->schemaAsCarried());
		$this->assertSame('cases', (new DeletionCandidate('u', 'cases', null, 'delete'))->schemaAsCarried());
		$this->assertSame('unknown', (new DeletionCandidate('u', null, null, 'delete'))->schemaAsCarried());
	}
}
