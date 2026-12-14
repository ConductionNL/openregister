<?php

/**
 * Unit tests for the fallback of AbstractIntegrationProvider::__call().
 *
 * Covers:
 *  - a method that is not one of the linked-thing operations is refused as an
 *    undefined method, naming the concrete provider class
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Integration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/integration-registry/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration;

use BadMethodCallException;
use OCA\OpenRegister\Service\Integration\AbstractIntegrationProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The undefined-method fallback of AbstractIntegrationProvider.
 */
#[CoversClass(AbstractIntegrationProvider::class)]
class AbstractIntegrationProviderTailTest extends TestCase {

	/**
	 * A method outside list/get/create/update/delete is an undefined method of the concrete class.
	 *
	 * @return void
	 */
	public function testAnUnknownMethodIsAnUndefinedMethod(): void {
		$provider = new class extends AbstractIntegrationProvider {

			public function getId(): string {
				return 'tail';
			}//end getId()

			public function getLabel(): string {
				return 'Tail';
			}//end getLabel()

			public function getIcon(): string {
				return 'Cube';
			}//end getIcon()

			public function getRequiredApp(): ?string {
				return null;
			}//end getRequiredApp()

			public function getStorageStrategy(): string {
				return 'magic-column';
			}//end getStorageStrategy()

			public function isEnabled(): bool {
				return true;
			}//end isEnabled()
		};

		$this->expectException(BadMethodCallException::class);
		$this->expectExceptionMessageMatches('/^Call to undefined method .+::archive\(\)$/');
		$provider->archive('x');
	}//end testAnUnknownMethodIsAnUndefinedMethod()
}//end class
