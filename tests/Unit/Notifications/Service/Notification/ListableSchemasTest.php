<?php

/**
 * Tests for ListableSchemas.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Kernel\Contracts\ActiveOrganisationReaderInterface;
use OCA\OpenRegister\Notifications\Service\Notification\ListableSchemas;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The listed schemas: one row per owning app and slug, the active organisation's copy first.
 */
class ListableSchemasTest extends TestCase {

	/**
	 * Build a schema row.
	 *
	 * @param int         $id           The id.
	 * @param string      $slug         The slug.
	 * @param string      $version      The version.
	 * @param string|null $organisation The owning organisation uuid.
	 *
	 * @return Schema The schema.
	 */
	private function schema(int $id, string $slug, string $version, ?string $organisation = null): Schema {
		$schema = new Schema();
		$schema->setId($id);
		$schema->setSlug($slug);
		$schema->setVersion($version);
		$schema->setOrganisation($organisation);
		return $schema;
	}//end schema()

	/**
	 * Ids of the listed schemas, in order.
	 *
	 * @param array<int, Schema>|null $schemas The schemas.
	 *
	 * @return array<int, int> The ids.
	 */
	private function ids(?array $schemas): array {
		return array_map(static fn (Schema $schema): int => (int)$schema->getId(), $schemas ?? []);
	}//end ids()

	/**
	 * The higher version of one slug is the only one listed.
	 *
	 * @return void
	 */
	public function testHighestVersionOfASlugWins(): void {
		$mapper = $this->createMock(SchemaMapper::class);
		$mapper->method('findAll')->willReturn([$this->schema(1, 'lead', '1.0.0'), $this->schema(2, 'lead', '1.2.0'), $this->schema(3, 'task', '1.0.0')]);

		$listed = (new ListableSchemas($mapper, $this->createMock(LoggerInterface::class)))->find();

		$this->assertSame([2, 3], $this->ids($listed));
	}//end testHighestVersionOfASlugWins()

	/**
	 * With equal versions the higher id wins.
	 *
	 * @return void
	 */
	public function testHigherIdBreaksAVersionTie(): void {
		$mapper = $this->createMock(SchemaMapper::class);
		$mapper->method('findAll')->willReturn([$this->schema(5, 'lead', '1.0.0'), $this->schema(4, 'lead', '1.0.0')]);

		$listed = (new ListableSchemas($mapper, $this->createMock(LoggerInterface::class)))->find();

		$this->assertSame([5], $this->ids($listed));
	}//end testHigherIdBreaksAVersionTie()

	/**
	 * A copy the active organisation reads beats a newer copy only another membership holds.
	 *
	 * @return void
	 */
	public function testActiveOrganisationCopyBeatsNewerMemberCopy(): void {
		$mapper = $this->createMock(SchemaMapper::class);
		$mapper->method('findAll')->willReturnCallback(
			fn (?int $limit=null, ?int $offset=null, ?array $filters=[], ?array $searchConditions=[], ?array $searchParams=[], ?array $_extend=[], bool $_rbac=true, bool $_multitenancy=true): array => ($_multitenancy === false)
				? [$this->schema(1, 'lead', '1.0.0'), $this->schema(9, 'lead', '2.0.0', 'org-b'), $this->schema(8, 'note', '1.0.0', 'org-c'), $this->schema(7, 'open', '1.0.0')]
				: [$this->schema(1, 'lead', '1.0.0')]
		);
		$organisations = $this->createMock(ActiveOrganisationReaderInterface::class);
		$organisations->method('memberOrganisationUuids')->willReturn(['org-b']);

		$listed = (new ListableSchemas($mapper, $this->createMock(LoggerInterface::class), $organisations))->find();

		// Schema 1 (active copy) beats the newer 9; 7 has no organisation and is added; 8 belongs to a non-member.
		$this->assertSame([1, 7], $this->ids($listed));
	}//end testActiveOrganisationCopyBeatsNewerMemberCopy()

	/**
	 * A failing read yields null and a warning, not an exception.
	 *
	 * @return void
	 */
	public function testUnreadableSchemasYieldNull(): void {
		$mapper = $this->createMock(SchemaMapper::class);
		$mapper->method('findAll')->willThrowException(new \RuntimeException('down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning');

		$this->assertNull((new ListableSchemas($mapper, $logger))->find());
	}//end testUnreadableSchemasYieldNull()
}//end class
