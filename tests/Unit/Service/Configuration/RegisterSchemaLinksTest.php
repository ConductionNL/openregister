<?php

/**
 * Unit tests for RegisterSchemaLinks.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Configuration\ImportComponent;
use OCA\OpenRegister\Service\Configuration\ImportRun;
use OCA\OpenRegister\Service\Configuration\RegisterSchemaLinks;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A register's schema slugs become the created schemas' ids, and it inherits
 * the configuration's type only when it has none.
 */
#[CoversClass(RegisterSchemaLinks::class)]
#[UsesClass(ImportComponent::class)]
#[UsesClass(ImportRun::class)]
#[UsesClass(Configuration::class)]
#[UsesClass(Schema::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class RegisterSchemaLinksTest extends TestCase {

	/**
	 * A schema entity with an id.
	 *
	 * @param int $id The schema id.
	 *
	 * @return Schema
	 */
	private static function schema(int $id): Schema {
		$schema = new Schema();
		$schema->setId($id);
		return $schema;
	}//end schema()

	/**
	 * An import run with the given data and failed schemas.
	 *
	 * @param array $data          The import data.
	 * @param array $failedSchemas The schemas the schema pass rejected.
	 *
	 * @return ImportRun
	 */
	private static function importRun(array $data=[], array $failedSchemas=[]): ImportRun {
		$run = new ImportRun(data: $data, configuration: new Configuration());
		$run->result = ['failed' => ['schemas' => $failedSchemas]];
		return $run;
	}//end importRun()

	/**
	 * Listed slugs become ids in order; a missing one is left out with a warning naming the rejection.
	 *
	 * @return void
	 */
	public function testSlugsBecomeIdsAndAMissingOneIsWarnedAbout(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->exactly(count: 2))->method('debug');
		$logger->expects($this->once())->method('warning')->with(
			'[ImportHandler] Schema with slug gone not found in schemasMap during register import. '
			.'It was REJECTED by the schema import phase (bad type). This register will be created without this schema reference.',
			$this->anything()
		);

		$links = new RegisterSchemaLinks(schemasMap: ['page' => self::schema(id: 3), 'menu' => self::schema(id: 4)], logger: $logger);
		$component = new ImportComponent(key: 'pub', data: ['schemas' => ['page', 'gone', 'menu']]);
		$links->prepare(run: self::importRun(failedSchemas: [['slug' => 'gone', 'key' => 'gone', 'error' => 'bad type']]), component: $component);

		self::assertSame(expected: [3, 4], actual: $component->data['schemas']);
	}//end testSlugsBecomeIdsAndAMissingOneIsWarnedAbout()

	/**
	 * A register without a schema list keeps its data as it is, apart from the inherited type.
	 *
	 * @return void
	 */
	public function testARegisterWithoutSchemasInheritsTheConfigurationType(): void {
		$links = new RegisterSchemaLinks(schemasMap: [], logger: $this->createMock(originalClassName: LoggerInterface::class));
		$component = new ImportComponent(key: 'pub', data: ['slug' => 'pub']);
		$links->prepare(run: self::importRun(data: ['x-openregister' => ['type' => 'mock']]), component: $component);

		self::assertSame(expected: ['slug' => 'pub', 'type' => 'mock'], actual: $component->data);
	}//end testARegisterWithoutSchemasInheritsTheConfigurationType()

	/**
	 * A register's own type wins, and an empty configuration type is not inherited.
	 *
	 * @return void
	 */
	public function testAnOwnTypeWinsAndAnEmptyTypeIsNotInherited(): void {
		$links = new RegisterSchemaLinks(schemasMap: [], logger: $this->createMock(originalClassName: LoggerInterface::class));

		$own = new ImportComponent(key: 'a', data: ['type' => 'production']);
		$links->prepare(run: self::importRun(data: ['x-openregister' => ['type' => 'mock']]), component: $own);
		self::assertSame(expected: 'production', actual: $own->data['type']);

		$none = new ImportComponent(key: 'b', data: []);
		$links->prepare(run: self::importRun(data: ['x-openregister' => ['type' => '']]), component: $none);
		self::assertArrayNotHasKey(key: 'type', array: $none->data);
	}//end testAnOwnTypeWinsAndAnEmptyTypeIsNotInherited()

	/**
	 * The reason names a rejection matched on slug or key, and otherwise the two-pass phase.
	 *
	 * @return void
	 */
	public function testMissingSchemaReason(): void {
		$run = self::importRun(failedSchemas: [['slug' => 'x', 'key' => 'person', 'error' => 'bad type']]);

		self::assertSame(expected: 'It was REJECTED by the schema import phase (bad type). ', actual: RegisterSchemaLinks::missingSchemaReason(run: $run, schemaSlug: 'person'));
		self::assertSame(expected: 'It was REJECTED by the schema import phase (bad type). ', actual: RegisterSchemaLinks::missingSchemaReason(run: $run, schemaSlug: 'x'));
		self::assertSame(expected: 'This schema should have been created in the TWO-PASS schema import phase. ', actual: RegisterSchemaLinks::missingSchemaReason(run: $run, schemaSlug: 'other'));
	}//end testMissingSchemaReason()
}//end class
