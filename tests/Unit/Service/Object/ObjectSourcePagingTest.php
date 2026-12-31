<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\ObjectSourcePageReader;
use OCA\OpenRegister\Service\Object\ObjectSourceQuery;
use OCA\OpenRegister\Service\Object\ObjectSourceWindow;
use OCA\OpenRegister\Service\ObjectSource\ObjectSourceProvider;
use OCA\OpenRegister\Service\ObjectSourceRead;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(\OCA\OpenRegister\Service\Object\ObjectSourcePageReader::class)]
#[CoversClass(\OCA\OpenRegister\Service\Object\ObjectSourceQuery::class)]
#[CoversClass(\OCA\OpenRegister\Service\Object\ObjectSourceWindow::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSourceRead::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ObjectSourceDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class ObjectSourcePagingTest extends TestCase {
	public function testANegativeOffsetCountsAsZero(): void {
		$this->assertSame(0, (new ObjectSourceWindow(['offset' => -5]))->offset);
	}//end testANegativeOffsetCountsAsZero()

	public function testOnlyScalarAndListFieldsBecomeFilters(): void {
		$query = (new ObjectSourceQuery())->forProvider(
			['status' => 'open', 'tags' => ['a'], 'range' => ['gte' => 1], '@self' => 'x', '_search' => 'y', 'extend' => 'z']
		);

		$this->assertSame(['status' => 'open', 'tags' => ['a']], $query['filters']);
	}//end testOnlyScalarAndListFieldsBecomeFilters()

	public function testAnEnabledProviderIsNotAskedWithoutARegister(): void {
		$provider = $this->createMock(ObjectSourceProvider::class);
		$provider->method('isEnabled')->willReturn(true);
		$provider->expects($this->never())->method('findAll');
		$schema = new Schema();
		$schema->setConfiguration(['x-openregister-object-source' => ['provider' => 'stub']]);

		$read   = new ObjectSourceRead(provider: $provider, schema: $schema, query: [], config: []);
		$result = (new ObjectSourcePageReader(new NullLogger()))->read($read, null);

		$this->assertSame([], $result['results']);
		$this->assertSame(0, $result['total']);
	}//end testAnEnabledProviderIsNotAskedWithoutARegister()
}//end class
