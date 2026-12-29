<?php

/**
 * Tests for PropertyRbacWriteOnlyMethods, the write-only half of PropertyRbacHandler: what a read strips, which
 * declared locations an update omits, and how the stored values are carried forward onto that update.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\FieldRulesSourceInterface;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\PropertyRbacCaller;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCA\OpenRegister\Service\PropertyRbacRules;
use OCA\OpenRegister\Service\Rbac\OmittedWriteOnly;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Drives the trait through the real PropertyRbacHandler and its real write-only rules.
 *
 * @spec openspec/specs/row-field-level-security/spec.md#requirement-writeonly-properties-must-never-be-returned-on-any-read
 * @spec openspec/specs/row-field-level-security/spec.md#requirement-an-omitted-writeonly-value-must-be-preserved-on-save
 */
final class PropertyRbacWriteOnlyMethodsTest extends TestCase {

	/**
	 * The handler the trait is part of.
	 *
	 * @var PropertyRbacHandler
	 */
	private PropertyRbacHandler $handler;

	protected function setUp(): void {
		$this->handler = new PropertyRbacHandler(
			caller: new PropertyRbacCaller($this->createMock(IUserSession::class), $this->createMock(IGroupManager::class)),
			rules: new PropertyRbacRules($this->createMock(ConditionMatcher::class), $this->createMock(FieldRulesSourceInterface::class)),
			logger: new NullLogger()
		);
	}

	/**
	 * A Source-shaped schema: a top-level secret, and a nested one under `configuration` beside an ordinary setting.
	 *
	 * @return Schema
	 */
	private function sourceSchema(): Schema {
		$schema = new Schema();
		$schema->setSlug('source');
		$schema->setProperties(
			[
				'name'          => ['type' => 'string'],
				'apiToken'      => ['type' => 'string', 'writeOnly' => true],
				'configuration' => ['type' => 'object'],
			]
		);
		$schema->setConfiguration([Schema::WRITEONLY_PATHS_ANNOTATION => ['configuration.authentication.client_secret']]);

		return $schema;
	}

	public function testAReadStripsTheTopLevelAndTheNestedSecretAndKeepsTheRest(): void {
		$object = [
			'name'          => 'Zaaksysteem',
			'apiToken'      => 'tok-123',
			'configuration' => ['endpoint' => 'https://zaken.example', 'authentication' => ['client_secret' => 's3cret', 'client_id' => 'or']],
		];

		$this->assertSame(
			[
				'name'          => 'Zaaksysteem',
				'configuration' => ['endpoint' => 'https://zaken.example', 'authentication' => ['client_id' => 'or']],
			],
			$this->handler->stripWriteOnlyProperties($this->sourceSchema(), $object)
		);
	}

	public function testASchemaWithoutWriteOnlyPropertiesReturnsTheObjectUntouched(): void {
		$schema = new Schema();
		$schema->setProperties(['name' => ['type' => 'string'], 'apiToken' => ['type' => 'string']]);
		$object = ['name' => 'a', 'apiToken' => 'visible'];

		$this->assertSame($object, $this->handler->stripWriteOnlyProperties($schema, $object));
	}

	public function testAnUpdateThatOmitsBothSecretsReportsBothPaths(): void {
		$incoming = ['name' => 'renamed', 'configuration' => ['endpoint' => 'https://new.example']];

		$paths = $this->handler->collectOmittedWriteOnlyPaths($this->sourceSchema(), $incoming);
		sort($paths);

		$this->assertSame(['apiToken', 'configuration.authentication.client_secret'], $paths);
	}

	public function testAnExplicitNullIsNotOmitted(): void {
		$incoming = [
			'name'          => 'renamed',
			'apiToken'      => null,
			'configuration' => ['authentication' => ['client_secret' => null]],
		];

		$this->assertSame([], $this->handler->collectOmittedWriteOnlyPaths($this->sourceSchema(), $incoming));
	}

	public function testRestoreCarriesOnlyTheOmittedLeavesForwardAndKeepsTheSiblingEdit(): void {
		$stored   = [
			'name'          => 'Zaaksysteem',
			'apiToken'      => 'tok-123',
			'configuration' => ['endpoint' => 'https://zaken.example', 'authentication' => ['client_secret' => 's3cret']],
		];
		$prepared = ['name' => 'renamed', 'configuration' => ['endpoint' => 'https://new.example']];
		$omitted  = new OmittedWriteOnly(stored: $stored, paths: ['apiToken', 'configuration.authentication.client_secret']);

		$restored = $this->handler->restoreWriteOnlyValues($prepared, $omitted);

		$this->assertSame('renamed', $restored['name']);
		$this->assertSame('tok-123', $restored['apiToken']);
		$this->assertSame('https://new.example', $restored['configuration']['endpoint']);
		$this->assertSame('s3cret', $restored['configuration']['authentication']['client_secret']);
	}

	public function testRestoreLeavesALocationThatWasNeverStoredAbsent(): void {
		$prepared = ['name' => 'renamed'];
		$omitted  = new OmittedWriteOnly(stored: ['name' => 'old'], paths: ['apiToken']);

		$this->assertSame(['name' => 'renamed'], $this->handler->restoreWriteOnlyValues($prepared, $omitted));
	}
}
