<?php

/**
 * An organisation edit writes one administrative row, named by the organisation's own uuid.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-05-history-schema-and-settings-edits-audited/design.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\OrganisationInterface;
use OCA\OpenRegister\Service\Audit\EntityEditAuditor;
use OCA\OpenRegister\Service\WriteCause;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Audit\EntityEditAuditor::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AuditRowWriter::class)]
#[UsesClass(\OCA\OpenRegister\Service\WriteCause::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class EntityEditAuditorOrganisationTest extends TestCase {

	/**
	 * The rows the audit trail received.
	 *
	 * @var array<int, AuditTrail>
	 */
	private array $written = [];

	protected function tearDown(): void {
		(new WriteCause())->reset();
	}

	/**
	 * The auditor over a recording audit trail, with nobody signed in.
	 *
	 * @return EntityEditAuditor
	 */
	private function auditor(): EntityEditAuditor {
		$mapper = $this->createMock(AuditTrailMapperInterface::class);
		$mapper->method('insertAuditTrails')->willReturnCallback(
			function (array $entries): array {
				array_push($this->written, ...$entries);
				return $entries;
			}
		);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);

		return new EntityEditAuditor($mapper, $session, $this->createMock(LoggerInterface::class));
	}

	/**
	 * An organisation that serialises to the given value.
	 *
	 * @param mixed $json What jsonSerialize returns.
	 *
	 * @return OrganisationInterface
	 */
	private static function organisation(mixed $json): OrganisationInterface {
		return new class($json) implements OrganisationInterface {
			public function __construct(private readonly mixed $json) {
			}

			public function jsonSerialize(): mixed {
				return $this->json;
			}
		};
	}

	/**
	 * The only written row.
	 *
	 * @return AuditTrail
	 */
	private function onlyRow(): AuditTrail {
		$this->assertCount(1, $this->written);
		return $this->written[0];
	}

	public function testACreatedOrganisationIsNamedByItsOwnUuidAndSlug(): void {
		$org = self::organisation(['uuid' => 'org-uuid-1', 'slug' => 'zuiddrecht', 'name' => 'Gemeente Zuiddrecht']);
		$this->assertSame(1, $this->auditor()->recordCreated($org));
		$row = $this->onlyRow();
		$this->assertSame('organisation.created', $row->getAction());
		$this->assertSame('org-uuid-1', $row->getOrganisationId());
		$this->assertNull($row->getSchema());
		$this->assertNull($row->getRegister());
		$this->assertSame('system', $row->getUser());
		$this->assertSame('System', $row->getUserName());
		$this->assertSame(
			['slug' => 'zuiddrecht', 'title' => 'Gemeente Zuiddrecht', 'version' => null, 'properties' => []],
			$row->getChanged()
		);
	}

	public function testAnUpdatedOrganisationCarriesItsSlugAndNoVersions(): void {
		$old = self::organisation(['uuid' => 'org-uuid-1', 'slug' => 'zuiddrecht', 'name' => 'Zuiddrecht']);
		$new = self::organisation(['uuid' => 'org-uuid-1', 'slug' => 'zuiddrecht', 'name' => 'Gemeente Zuiddrecht']);
		$this->assertSame(1, $this->auditor()->recordUpdated($old, $new));
		$row = $this->onlyRow();
		$this->assertSame('organisation.updated', $row->getAction());
		$this->assertSame(
			['slug' => 'zuiddrecht', 'fields' => [['path' => 'name', 'old' => 'Zuiddrecht', 'new' => 'Gemeente Zuiddrecht']]],
			$row->getChanged()
		);
	}

	public function testADeletedOrganisationKeepsOnlyTheHashOfItsDefinition(): void {
		$json = ['uuid' => 'org-uuid-1', 'slug' => 'zuiddrecht', 'name' => 'Gemeente Zuiddrecht'];
		$this->assertSame(1, $this->auditor()->recordDeleted(self::organisation($json)));
		$row = $this->onlyRow();
		$this->assertSame('organisation.deleted', $row->getAction());
		$this->assertSame(
			[
				'slug' => 'zuiddrecht',
				'title' => 'Gemeente Zuiddrecht',
				'version' => null,
				'propertyCount' => 0,
				'sha256' => hash('sha256', (string)json_encode($json)),
			],
			$row->getChanged()
		);
	}

	public function testNonStringIdentityValuesAreLeftOutRatherThanCast(): void {
		$this->auditor()->recordCreated(self::organisation(['uuid' => 7, 'slug' => ['x'], 'name' => 12]));
		$row = $this->onlyRow();
		$this->assertNull($row->getOrganisationId());
		$this->assertSame(['slug' => null, 'title' => null, 'version' => null, 'properties' => []], $row->getChanged());
	}

	public function testAnOrganisationThatDoesNotSerialiseToAMapHasNoIdentity(): void {
		$this->auditor()->recordCreated(self::organisation('not a map'));
		$row = $this->onlyRow();
		$this->assertNull($row->getOrganisationId());
		$this->assertSame(['slug' => null, 'title' => null, 'version' => null, 'properties' => []], $row->getChanged());
	}

	public function testACredentialAddedOrRemovedIsMaskedOnlyOnTheSideThatHasIt(): void {
		$fields = $this->auditor()->diff(
			['title' => 'A', 'password' => 'old'],
			['title' => 'A', 'token' => 'new']
		);
		$this->assertSame(
			[
				['path' => 'password', 'old' => EntityEditAuditor::MASK, 'new' => null],
				['path' => 'token', 'old' => null, 'new' => EntityEditAuditor::MASK],
			],
			$fields
		);
	}

	public function testANestedCredentialThatIsNullStaysNull(): void {
		$fields = $this->auditor()->diff(
			['configuration' => ['source' => ['url' => 'https://a', 'secret' => null]]],
			['configuration' => ['source' => ['url' => 'https://b', 'secret' => null]]]
		);
		$this->assertSame(
			[['path' => 'configuration.source', 'old' => ['url' => 'https://a', 'secret' => null], 'new' => ['url' => 'https://b', 'secret' => null]]],
			$fields
		);
	}
}
