<?php

/**
 * The mail seams of the integration component.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Integration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Integration;
use OCA\OpenRegister\Contract\EmailLinkReaderInterface;
use OCA\OpenRegister\Contract\ReplyThreadResolutionInterface;
use OCA\OpenRegister\Service\EmailLinkService;
use OCA\OpenRegister\Notifications\Service\ReplyThreadService;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use Psr\Container\ContainerInterface;

/**
 * Registers the published read of an object's linked emails and the granted
 * resolve of a reply's headers.
 *
 * IntegrationSeamFactories::registerSeams() calls registerMailSeams() once.
 *
 * @spec openspec/specs/integration-email/spec.md
 */
final class IntegrationMailSeams {

	/**
	 * Register the mail seams: the published email-link read and the reply-thread resolve.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/integration-email/spec.md
	 */
	public function registerMailSeams(IRegistrationContext $context): void {
		// The published read of an object's linked emails, for consuming apps.
		$context->registerService(EmailLinkReaderInterface::class, static fn (ContainerInterface $c) => $c->get(EmailLinkService::class));

		// The granted resolve of a reply's headers (ADR-099), for a mail intake.
		$context->registerService(ReplyThreadResolutionInterface::class, static fn (ContainerInterface $c) => $c->get(ReplyThreadService::class));
	}//end registerMailSeams()
}//end class
