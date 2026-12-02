<?php

/**
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Test fixture: an e2e stack without Collabora still converts ODT to PDF.
 */

declare(strict_types=1);

namespace OCA\OfficeStandIn\AppInfo;

use OCA\OfficeStandIn\SofficeConversionProvider;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Registers the soffice conversion provider.
 */
class Application extends App implements IBootstrap {
	public const APP_ID = 'office_stand_in';

	public function __construct() {
		parent::__construct(self::APP_ID);
	}

	public function register(IRegistrationContext $context): void {
		$context->registerFileConversionProvider(SofficeConversionProvider::class);
	}

	public function boot(IBootContext $context): void {
	}
}
