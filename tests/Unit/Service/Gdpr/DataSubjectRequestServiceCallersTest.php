<?php

declare(strict_types=1);

/**
 * DataSubjectRequestService callers depend on its interface
 *
 * The erasure, retention and export classes reach the data-subject request
 * service through DataSubjectRequestServiceInterface, so the concrete class
 * is named only by its container binding (openregister#16979). This test
 * pins that: it fails when a caller is typed against the concrete class
 * again, or when the interface stops declaring a method those callers use.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Gdpr
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Gdpr;

use OCA\OpenRegister\Service\Gdpr\DataSubjectRequestService;
use OCA\OpenRegister\Service\Gdpr\DataSubjectRequestServiceInterface;
use OCA\OpenRegister\Service\Gdpr\Erasure\ErasurePreviewService;
use OCA\OpenRegister\Service\Gdpr\Erasure\ErasureRunner;
use OCA\OpenRegister\Service\Gdpr\Export\ExportDossierSources;
use OCA\OpenRegister\Service\Gdpr\Export\SubjectExportQueue;
use OCA\OpenRegister\Service\Gdpr\Retention\RetentionSweepSources;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionNamedType;

/**
 * Every caller of the data-subject request service types its interface.
 */
#[CoversNothing]
class DataSubjectRequestServiceCallersTest extends TestCase {

	/**
	 * The callers and the constructor parameter that holds the service.
	 *
	 * @return array<string, array{0: class-string, 1: string}>
	 */
	public static function callers(): array {
		return [
			'erasure runner'         => [ErasureRunner::class, 'subjects'],
			'erasure preview'        => [ErasurePreviewService::class, 'subjects'],
			'retention sweep'        => [RetentionSweepSources::class, 'dsrService'],
			'export dossier sources' => [ExportDossierSources::class, 'dsrService'],
			'subject export queue'   => [SubjectExportQueue::class, 'subjects'],
		];
	}//end callers()

	/**
	 * The constructor parameter is typed against the interface, not the class.
	 *
	 * @param class-string $caller    The class that uses the service.
	 * @param string       $parameter The constructor parameter holding it.
	 *
	 * @return void
	 */
	#[DataProvider('callers')]
	public function testCallerTypesTheInterface(string $caller, string $parameter): void {
		$constructor = (new ReflectionClass($caller))->getConstructor();
		$this->assertNotNull($constructor, $caller.' has no constructor.');

		$found = null;
		foreach ($constructor->getParameters() as $candidate) {
			if ($candidate->getName() === $parameter) {
				$found = $candidate;
			}
		}

		$this->assertNotNull($found, $caller.' has no constructor parameter $'.$parameter.'.');
		$type = $found->getType();
		$this->assertInstanceOf(ReflectionNamedType::class, $type);
		$this->assertSame(DataSubjectRequestServiceInterface::class, $type->getName());
	}//end testCallerTypesTheInterface()

	/**
	 * The interface declares every method the callers invoke, and the class implements it.
	 *
	 * @return void
	 */
	public function testInterfaceDeclaresWhatCallersUse(): void {
		$interface = new ReflectionClass(DataSubjectRequestServiceInterface::class);
		foreach (['findSubjectObjects', 'pseudonymiseObject', 'erase', 'assembleAccessExport'] as $method) {
			$this->assertTrue($interface->hasMethod($method), 'The interface lacks '.$method.'().');
		}

		$this->assertTrue(is_subclass_of(DataSubjectRequestService::class, DataSubjectRequestServiceInterface::class));
		$this->assertSame('pseudonymise', DataSubjectRequestServiceInterface::ERASE_MODE_PSEUDONYMISE);
		$this->assertSame('whole-object', DataSubjectRequestServiceInterface::ERASE_MODE_WHOLE_OBJECT);
	}//end testInterfaceDeclaresWhatCallersUse()
}//end class
