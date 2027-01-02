<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for methods no test named: StateFieldWrite (create vs edit,
 * the edit state, per-property change), LifecycleCreate (initial declared,
 * a chosen state, filling only a real initial, refusal stops the event),
 * TagColour::applyIfUncoloured (only an uncoloured tag gets a colour, a
 * failing update is logged), ShareUrlBuilder::absolute (the CLI base URL
 * outside a request, the URL generator inside one), FileSourceOrder,
 * SearchProviderIdentity and ThresholdRun::stateKey.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Files\Db\FileSourceOrder;
use OCA\OpenRegister\Files\Service\File\ShareUrlBuilder;
use OCA\OpenRegister\Files\Service\File\TagColour;
use OCA\OpenRegister\Listener\LifecycleCreate;
use OCA\OpenRegister\Listener\LifecycleDeclaration;
use OCA\OpenRegister\Listener\Support\StateFieldVersion;
use OCA\OpenRegister\Listener\Support\StateFieldWrite;
use OCA\OpenRegister\Search\SearchProviderClaim;
use OCA\OpenRegister\Search\SearchProviderDisplay;
use OCA\OpenRegister\Search\SearchProviderIdentity;
use OCA\OpenRegister\Search\Service\Aggregation\ThresholdRun;
use OCP\IConfig;
use OCP\IURLGenerator;
use OCP\SystemTag\ISystemTag;
use OCP\SystemTag\ISystemTagManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Listener\Support\StateFieldWrite::class)]
#[CoversClass(\OCA\OpenRegister\Listener\LifecycleCreate::class)]
#[CoversClass(\OCA\OpenRegister\Files\Service\File\TagColour::class)]
#[CoversClass(\OCA\OpenRegister\Files\Service\File\ShareUrlBuilder::class)]
#[CoversClass(\OCA\OpenRegister\Files\Db\FileSourceOrder::class)]
#[CoversClass(\OCA\OpenRegister\Search\SearchProviderIdentity::class)]
#[CoversClass(\OCA\OpenRegister\Search\Service\Aggregation\ThresholdRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Event\AbstractObjectEntityEvent::class)]
#[UsesClass(\OCA\OpenRegister\Listener\LifecycleDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Listener\Support\StateFieldVersion::class)]
#[UsesTrait(\OCA\OpenRegister\Event\WriteVetoState::class)]
#[UsesClass(\OCA\OpenRegister\Event\ObjectCreatingEvent::class)]
#[UsesClass(\OCA\OpenRegister\Search\SearchProviderClaim::class)]
#[UsesClass(\OCA\OpenRegister\Search\SearchProviderDisplay::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\Objects\QuietWrites::class)]
final class StateUrlAndIdentityObjectsTest extends TestCase {

	public function testACreateHasNoOldData(): void {
		$write = new StateFieldWrite(['field' => 'status'], new StateFieldVersion(['status' => 'new', 'a' => 1], 'new'), null);

		$this->assertTrue($write->isCreate());
		$this->assertSame([], $write->oldData());
		$this->assertNull($write->fromState);
		$this->assertSame('new', $write->editState());
		$this->assertTrue($write->changes('a'));
		$this->assertFalse($write->changes('missing'));
	}

	public function testAnEditComparesWithTheStoredVersion(): void {
		$write = new StateFieldWrite(
			['field' => 'status'],
			new StateFieldVersion(['status' => 'closed', 'a' => 1, 'b' => null, 'c' => '2'], 'closed'),
			new StateFieldVersion(['status' => 'open', 'a' => 1, 'c' => 2], 'open')
		);

		$this->assertFalse($write->isCreate());
		$this->assertSame(['status' => 'open', 'a' => 1, 'c' => 2], $write->oldData());
		$this->assertSame('open', $write->editState());
		$this->assertTrue($write->changes('status'));
		$this->assertFalse($write->changes('a'));
		$this->assertFalse($write->changes('b'));
		$this->assertTrue($write->changes('c'));

		// A property the write leaves out is not a change, even when stored.
		$partial = new StateFieldWrite([], new StateFieldVersion(['a' => 1], null), new StateFieldVersion(['a' => 1, 'x' => 5], null));
		$this->assertFalse($partial->changes('x'));

		$stateless = new StateFieldWrite([], new StateFieldVersion([], 'closed'), new StateFieldVersion([], null));
		$this->assertFalse($stateless->isCreate());
		$this->assertSame('closed', $stateless->editState());
	}

	private function create(array $data, array $annotation): array {
		$object = new ObjectEntity();
		$object->setObject($data);
		$event = new ObjectCreatingEvent($object);

		return [new LifecycleCreate($event, new LifecycleDeclaration(new Schema(), $annotation)), $event, $object];
	}

	public function testAnInitialStateNeedsAFieldAndAnInitialKey(): void {
		$this->assertTrue($this->create([], ['field' => 'status', 'initial' => null])[0]->declaresInitial());
		$this->assertFalse($this->create([], ['field' => 'status'])[0]->declaresInitial());
		$this->assertFalse($this->create([], ['initial' => 'open'])[0]->declaresInitial());
	}

	public function testAChosenStateIsAnyNonEmptyValue(): void {
		[$create] = $this->create(['status' => 'review'], ['field' => 'status']);
		$this->assertSame('review', $create->chosen());
		$this->assertTrue($create->hasChosen());

		$this->assertFalse($this->create(['status' => ''], ['field' => 'status'])[0]->hasChosen());
		$this->assertFalse($this->create([], ['field' => 'status'])[0]->hasChosen());
		$this->assertTrue($this->create(['status' => 0], ['field' => 'status'])[0]->hasChosen());
	}

	public function testFillWritesOnlyARealInitial(): void {
		[$create, , $object] = $this->create(['title' => 'x'], ['field' => 'status', 'initial' => 'open']);

		$create->fill(null);
		$create->fill('');
		$this->assertArrayNotHasKey('status', $object->getObject());

		$create->fill('open');
		$this->assertSame('open', $object->getObject()['status']);
		$this->assertSame('x', $object->getObject()['title']);
	}

	public function testACreateRefusalStopsTheEvent(): void {
		[$create, $event] = $this->create([], ['field' => 'status']);

		$create->refuse(['status' => 'unknown state']);
		$this->assertTrue($event->isPropagationStopped());
		$this->assertSame(['status' => 'unknown state'], $event->getErrors());
	}

	private function tag(string $colour): ISystemTag {
		$tag = $this->createMock(ISystemTag::class);
		$tag->method('getId')->willReturn('7');
		$tag->method('getName')->willReturn('Spoed');
		$tag->method('isUserVisible')->willReturn(true);
		$tag->method('isUserAssignable')->willReturn(false);
		$tag->method('getColor')->willReturn($colour);
		return $tag;
	}

	public function testOnlyAnUncolouredTagGetsAColour(): void {
		$manager = $this->createMock(ISystemTagManager::class);
		$manager->expects($this->once())->method('updateTag')->with('7', 'Spoed', true, false, 'd94c3d');
		$colour = new TagColour($manager, $this->createMock(LoggerInterface::class));

		$colour->applyIfUncoloured($this->tag(''), null);
		$colour->applyIfUncoloured($this->tag(''), '');
		$colour->applyIfUncoloured($this->tag('00ff00'), 'd94c3d');
		$colour->applyIfUncoloured($this->tag(''), 'd94c3d');
	}

	public function testAFailedColourUpdateIsLogged(): void {
		$manager = $this->createMock(ISystemTagManager::class);
		$manager->method('updateTag')->willThrowException(new Exception('locked'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringContains('Could not colour tag Spoed: locked'));

		(new TagColour($manager, $logger))->applyIfUncoloured($this->tag(''), 'd94c3d');
	}

	public function testOutsideARequestTheCliUrlIsTheBase(): void {
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValueString')->with('overwrite.cli.url', '')->willReturn('https://cloud.example/');
		$urls = $this->createMock(IURLGenerator::class);
		$urls->expects($this->never())->method('getAbsoluteURL');

		$builder = new ShareUrlBuilder($urls, $config, 'cli');
		$this->assertSame('https://cloud.example/apps/x', $builder->absolute('apps/x'));
		$this->assertSame('https://cloud.example/index.php/s/a%2Fb', $builder->shareLink('a/b'));
		$this->assertSame('https://cloud.example/apps/x', (new ShareUrlBuilder($urls, $config, 'phpdbg'))->absolute('//apps/x'));
	}

	public function testWithoutACliUrlTheBaseUrlIsUsed(): void {
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValueString')->willReturn('');
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('getBaseUrl')->willReturn('http://localhost/');

		$this->assertSame('http://localhost/apps/x', (new ShareUrlBuilder($urls, $config, 'cli'))->absolute('/apps/x'));
	}

	public function testInsideARequestTheUrlGeneratorDecides(): void {
		$config = $this->createMock(IConfig::class);
		$config->expects($this->never())->method('getSystemValueString');
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('getAbsoluteURL')->willReturnCallback(static fn (string $path): string => 'https://host'.$path);

		$this->assertSame('https://host/apps/x', (new ShareUrlBuilder($urls, $config, 'fpm-fcgi'))->absolute('apps/x'));
	}

	public function testFileSourceOrderFallsBackSafely(): void {
		$this->assertSame(['last_extracted', 'DESC'], [(new FileSourceOrder())->column(), (new FileSourceOrder())->direction()]);
		$this->assertSame(['fc.name', 'ASC'], [(new FileSourceOrder('fileName', 'asc'))->column(), (new FileSourceOrder('fileName', 'asc'))->direction()]);
		$this->assertSame('chunk_count', (new FileSourceOrder('chunkCount'))->column());
		$this->assertSame('fc.size', (new FileSourceOrder('fileSize'))->column());
		$this->assertSame('last_extracted', (new FileSourceOrder('name; DROP TABLE'))->column());
		$this->assertSame('DESC', (new FileSourceOrder('fileName', 'ASC; --'))->direction());
	}

	public function testAProviderClaimsNormalisedPairs(): void {
		$this->assertSame('zaken::besluit', SearchProviderIdentity::pairKey(' Zaken ', 'BESLUIT '));

		$provider = new SearchProviderIdentity(new SearchProviderClaim('dossiq', ['zaken::besluit']), new SearchProviderDisplay('Dossiq', 20));
		$this->assertTrue($provider->claims('Zaken', 'Besluit'));
		$this->assertFalse($provider->claims('zaken', 'zaak'));
		$this->assertFalse($provider->isOpenRegister());
		$this->assertSame(['id' => 'dossiq', 'name' => 'Dossiq', 'order' => 20], $provider->jsonSerialize());
		$this->assertSame(['zaken::besluit'], $provider->pairs);
		$this->assertSame([], (new SearchProviderClaim('openregister'))->pairs);
		$this->assertTrue((new SearchProviderIdentity(new SearchProviderClaim('openregister'), new SearchProviderDisplay('OpenRegister', 0)))->isOpenRegister());
	}

	public function testAThresholdStateKeyNamesSchemaAndNotification(): void {
		$schema = new Schema();
		$schema->setId(42);

		$this->assertSame('threshold:42:overdue', (new ThresholdRun($schema, new ObjectEntity(), 'overdue'))->stateKey());
	}
}
