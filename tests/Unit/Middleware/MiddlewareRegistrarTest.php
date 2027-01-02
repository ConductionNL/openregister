<?php

/**
 * The middleware registrar registers the middlewares in the order Nextcloud runs them.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Middleware;

use OCA\OpenRegister\Middleware\MiddlewareRegistrar;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\TestCase;

class MiddlewareRegistrarTest extends TestCase {

	/**
	 * register() registers every middleware, in this order, and no service.
	 *
	 * @return void
	 */
	public function testRegistersTheMiddlewaresInOrder(): void {
		$registered = [];
		$globals    = [];
		$context    = $this->createMock(IRegistrationContext::class);
		$context->method('registerMiddleware')->willReturnCallback(
			function (string $class, bool $global = false) use (&$registered, &$globals): void {
				$registered[] = $class;
				if ($global === true) {
					$globals[] = $class;
				}
			}
		);
		$context->expects($this->never())->method('registerService');

		MiddlewareRegistrar::register(context: $context);

		$this->assertSame(
			[
				'OCA\OpenRegister\Middleware\ProblemDetailsMiddleware',
				'OCA\OpenRegister\Middleware\ErrorMessageTranslationMiddleware',
				'OCA\OpenRegister\Middleware\AddressAllowlistMiddleware',
				'OCA\OpenRegister\Middleware\ConsumerCredentialMiddleware',
				'OCA\OpenRegister\Middleware\PrincipalBarMiddleware',
				'OCA\OpenRegister\Middleware\LanguageMiddleware',
				'OCA\OpenRegister\Middleware\TenantQuotaMiddleware',
				'OCA\OpenRegister\Middleware\RevealAuditMiddleware',
				'OCA\OpenRegister\Middleware\ScheduleRefusalMiddleware',
				'OCA\OpenRegister\Middleware\ParameterRangeMiddleware',
				'OCA\OpenRegister\Middleware\RateLimitMiddleware',
				'OCA\OpenRegister\Middleware\PublicApiCorsMiddleware',
				'OCA\OpenRegister\Middleware\ChatCompatMiddleware',
				'OCA\OpenRegister\Middleware\LoadSheddingMiddleware',
				'OCA\OpenRegister\Middleware\ObjectSourceErrorMiddleware',
				'OCA\OpenRegister\Middleware\EncryptedFieldFilterMiddleware',
				'OCA\OpenRegister\Middleware\PortalPropertyMiddleware',
				'OCA\OpenRegister\Middleware\ConditionGroupMiddleware',
				'OCA\OpenRegister\Middleware\UnknownMetadataFieldMiddleware',
				'OCA\OpenRegister\Middleware\RelatedRowFilterMiddleware',
				'OCA\OpenRegister\Middleware\MaintenanceModeMiddleware',
				'OCA\OpenRegister\Middleware\LeanListenerManifestMiddleware',
				'OCA\OpenRegister\Middleware\ApiVersionMiddleware',
				'OCA\OpenRegister\Middleware\UnversionedPathDeprecationMiddleware',
				'OCA\OpenRegister\Middleware\ApiCallerMiddleware',
				'OCA\OpenRegister\Middleware\SchemaChangeHeaderMiddleware',
				'OCA\OpenRegister\Middleware\ShapesGraphLinkMiddleware',
				'OCA\OpenRegister\Middleware\PersonalTokenGrantMiddleware',
				'OCA\OpenRegister\Middleware\SaveWarningsMiddleware',
				'OCA\OpenRegister\Middleware\RequestMetricsMiddleware',
				'OCA\OpenRegister\Middleware\AnonymousEnvelopeMiddleware',
			],
			$registered
		);
		$this->assertSame(
			[
				'OCA\OpenRegister\Middleware\ScheduleRefusalMiddleware',
				'OCA\OpenRegister\Middleware\PersonalTokenGrantMiddleware',
				'OCA\OpenRegister\Middleware\AnonymousEnvelopeMiddleware',
			],
			$globals
		);
	}//end testRegistersTheMiddlewaresInOrder()
}//end class
