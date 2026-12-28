<?php

/**
 * WebhookServiceCallersTest: the webhook jobs, listeners and controller helpers reach the webhook service through its interface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\Integration\IntegrationWiring;
use OCA\OpenRegister\Service\WebhookService;
use OCA\OpenRegister\Service\WebhookServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Only the binding and the class itself name WebhookService; every caller types the interface.
 */
#[CoversClass(WebhookService::class)]
final class WebhookServiceCallersTest extends TestCase {

	/**
	 * The lib directory.
	 *
	 * @var string
	 */
	private const LIB = __DIR__ . '/../../../lib';

	/**
	 * The lib files allowed to import or type the concrete class: none, the binding lives in integration-wiring-bindings.json.
	 *
	 * @var list<string>
	 */
	private const ALLOWED = [];

	/**
	 * The interface carries every method the callers use, and the binding points at the class.
	 *
	 * @return void
	 */
	public function testTheInterfaceCarriesWhatTheCallersUse(): void {
		foreach (['dispatchEvent', 'hasWebhooksFor', 'deliverWebhook', 'previewPayload', 'interceptRequest'] as $method) {
			$this->assertTrue(condition: method_exists(object_or_class: WebhookServiceInterface::class, method: $method), message: $method);
		}

		$implemented = class_implements(object_or_class: WebhookService::class);
		$this->assertContains(needle: WebhookServiceInterface::class, haystack: $implemented);
		$this->assertSame(expected: WebhookService::class, actual: IntegrationWiring::bindings()[WebhookServiceInterface::class]);
	}//end testTheInterfaceCarriesWhatTheCallersUse()

	/**
	 * No other lib file imports the concrete class or types against it.
	 *
	 * @return void
	 */
	public function testNoOtherLibFileNamesTheClass(): void {
		$lib    = (string) realpath(self::LIB);
		$naming = [];
		foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($lib)) as $file) {
			if ($file->getExtension() !== 'php') {
				continue;
			}

			$relative = substr($file->getPathname(), strlen($lib) + 1);
			if ($relative === 'Service/WebhookService.php') {
				continue;
			}

			if (preg_match('/\\\\WebhookService;|\\\\WebhookService::class|\bWebhookService\s+\$/', (string) file_get_contents($file->getPathname())) === 1) {
				$naming[] = $relative;
			}
		}

		sort($naming);
		$this->assertSame(expected: self::ALLOWED, actual: $naming, message: 'Type against WebhookServiceInterface instead.');
	}//end testNoOtherLibFileNamesTheClass()
}//end class
