<?php

declare(strict_types=1);

/**
 * EvidenceSourceRegistry Unit Tests
 *
 * Verifies that the registry keeps the first provider for a source id, warns
 * about a duplicate, looks providers up by id, lists them in registration
 * order whether enabled or not, and that withProviders() replaces the set.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Gdpr\Evidence
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Gdpr\Evidence;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Gdpr\Evidence\EvidenceSourceProvider;
use OCA\OpenRegister\Service\Gdpr\Evidence\EvidenceSourceRegistry;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Test class for EvidenceSourceRegistry.
 *
 * @spec openspec/specs/dsar-evidence-collection/spec.md
 */
class EvidenceSourceRegistryTest extends TestCase {

	/**
	 * Logger that receives the duplicate warnings.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The registry under test.
	 *
	 * @var EvidenceSourceRegistry
	 */
	private EvidenceSourceRegistry $registry;

	/**
	 * Build a registry with a mocked logger.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->logger   = $this->createMock(LoggerInterface::class);
		$this->registry = new EvidenceSourceRegistry($this->logger);
	}//end setUp()

	/**
	 * Build a provider stub with the given source id and enabled flag.
	 *
	 * @param string $sourceId The source id.
	 * @param bool   $enabled  Whether the provider reports itself enabled.
	 *
	 * @return EvidenceSourceProvider
	 */
	private function provider(string $sourceId, bool $enabled=true): EvidenceSourceProvider {
		$provider = $this->createStub(EvidenceSourceProvider::class);
		$provider->method('getSourceId')->willReturn($sourceId);
		$provider->method('isEnabled')->willReturn($enabled);
		return $provider;
	}//end provider()

	/**
	 * A new registry holds no providers.
	 *
	 * @return void
	 */
	public function testEmptyRegistryHasNoProviders(): void {
		$this->assertSame([], $this->registry->list());
		$this->assertSame([], $this->registry->listIds());
		$this->assertNull($this->registry->get('mail'));
	}//end testEmptyRegistryHasNoProviders()

	/**
	 * A registered provider is found by its source id and listed.
	 *
	 * @return void
	 */
	public function testAddedProviderIsFoundById(): void {
		$mail = $this->provider('mail');

		$this->assertTrue($this->registry->addProvider($mail));
		$this->assertSame($mail, $this->registry->get('mail'));
		$this->assertNull($this->registry->get('files'));
		$this->assertSame(['mail'], $this->registry->listIds());
	}//end testAddedProviderIsFoundById()

	/**
	 * A second provider with the same id is refused with a warning, and the first stays.
	 *
	 * @return void
	 */
	public function testDuplicateIdKeepsFirstAndWarns(): void {
		$first  = $this->provider('mail');
		$second = $this->provider('mail');

		$this->logger->expects($this->once())
			->method('warning')
			->with($this->logicalAnd(
				$this->stringContains('[EvidenceSourceRegistry]'),
				$this->stringContains('"mail"')
			));

		$this->assertTrue($this->registry->addProvider($first));
		$this->assertFalse($this->registry->addProvider($second));
		$this->assertSame($first, $this->registry->get('mail'));
		$this->assertCount(1, $this->registry->list());
	}//end testDuplicateIdKeepsFirstAndWarns()

	/**
	 * List and listIds return every provider in registration order, disabled ones included.
	 *
	 * @return void
	 */
	public function testListKeepsRegistrationOrderAndIncludesDisabled(): void {
		$files    = $this->provider('files');
		$mail     = $this->provider('mail', false);
		$calendar = $this->provider('calendar');

		$this->registry->addProvider($files);
		$this->registry->addProvider($mail);
		$this->registry->addProvider($calendar);

		$this->assertSame([$files, $mail, $calendar], $this->registry->list());
		$this->assertSame(['files', 'mail', 'calendar'], $this->registry->listIds());
	}//end testListKeepsRegistrationOrderAndIncludesDisabled()

	/**
	 * WithProviders replaces the whole set, and its own duplicates are refused the same way.
	 *
	 * @return void
	 */
	public function testWithProvidersReplacesTheSet(): void {
		$this->registry->addProvider($this->provider('legacy'));

		$files     = $this->provider('files');
		$mail      = $this->provider('mail');
		$duplicate = $this->provider('files');

		$this->logger->expects($this->once())->method('warning');

		$this->registry->withProviders([$files, $mail, $duplicate]);

		$this->assertNull($this->registry->get('legacy'));
		$this->assertSame($files, $this->registry->get('files'));
		$this->assertSame(['files', 'mail'], $this->registry->listIds());
	}//end testWithProvidersReplacesTheSet()

	/**
	 * WithProviders with an empty list empties the registry.
	 *
	 * @return void
	 */
	public function testWithProvidersEmptyClears(): void {
		$this->registry->addProvider($this->provider('mail'));

		$this->registry->withProviders([]);

		$this->assertSame([], $this->registry->list());
		$this->assertNull($this->registry->get('mail'));
	}//end testWithProvidersEmptyClears()
}//end class
