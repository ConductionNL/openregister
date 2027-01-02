<?php

/**
 * Direct tests for PersonLinkService::roleVocabulary(): a schema's configured linkRoles, normalised; nothing
 * for no schema, an unknown schema or a schema without the list.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ContactLinkMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\ContactService;
use OCA\OpenRegister\Service\PersonLinkEvents;
use OCA\OpenRegister\Service\PersonLinkService;
use OCA\OpenRegister\Service\PersonLinkTargets;
use OCA\OpenRegister\Service\UserLinkWriter;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\PersonLinkService::class)]
#[UsesClass(\OCA\OpenRegister\Service\PersonLinkTargets::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\VocabularyEntries::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\SchemaHydrateInput::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\PersonLinkChanges::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\PersonLinkContactWriter::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\PersonLinkRoles::class)]
final class PersonLinkRoleVocabularyTest extends TestCase {

	/**
	 * Schema ids looked up.
	 *
	 * @var list<int>
	 */
	private array $finds = [];

	/**
	 * A service over one schema (id 5) with the given configuration.
	 *
	 * @param array|null $configuration The schema configuration.
	 *
	 * @return PersonLinkService
	 */
	private function service(?array $configuration): PersonLinkService {
		$schema = new Schema();
		$schema->setConfiguration($configuration);
		$schemas = $this->createStub(SchemaMapperInterface::class);
		$schemas->method('find')->willReturnCallback(
			function (int|string $id) use ($schema): Schema {
				$this->finds[] = (int) $id;
				if ((int) $id !== 5) {
					throw new DoesNotExistException('no schema');
				}

				return $schema;
			}
		);

		return new PersonLinkService(
			$this->createStub(ContactLinkMapperInterface::class),
			new PersonLinkTargets($this->createStub(ContactService::class), $this->createStub(UserLinkWriter::class)),
			$schemas,
			$this->createStub(PersonLinkEvents::class)
		);
	}

	/**
	 * The configured roles come back normalised: a bare string becomes key and label.
	 *
	 * @return void
	 */
	public function testTheConfiguredRolesComeBackNormalised(): void {
		$service = $this->service(['linkRoles' => ['aanvrager', ['key' => 'gemachtigde', 'label' => 'Gemachtigde']]]);

		$this->assertSame(
			[['key' => 'aanvrager', 'label' => 'aanvrager'], ['key' => 'gemachtigde', 'label' => 'Gemachtigde']],
			$service->roleVocabulary(5)
		);
	}

	/**
	 * No schema id: nothing, and no lookup.
	 *
	 * @return void
	 */
	public function testNoSchemaIdMeansNoRolesAndNoLookup(): void {
		$this->assertSame([], $this->service(['linkRoles' => ['aanvrager']])->roleVocabulary(null));
		$this->assertSame([], $this->finds);
	}

	/**
	 * An unknown schema yields nothing.
	 *
	 * @return void
	 */
	public function testAnUnknownSchemaYieldsNothing(): void {
		$this->assertSame([], $this->service(['linkRoles' => ['aanvrager']])->roleVocabulary(6));
		$this->assertSame([6], $this->finds);
	}

	/**
	 * A schema without linkRoles yields nothing.
	 *
	 * @return void
	 */
	public function testASchemaWithoutRolesYieldsNothing(): void {
		$this->assertSame([], $this->service([])->roleVocabulary(5));
		$this->assertSame([], $this->service(null)->roleVocabulary(5));
	}
}//end class
