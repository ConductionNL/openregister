<?php

/**
 * SchemaLinkAndConsentValidators: the consent, external-link and registry validators a schema save builds, behind their interfaces.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schemas
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schemas;

use OCA\OpenRegister\Service\Consent\ConsentAnnotationValidator;
use OCA\OpenRegister\Service\Consent\ConsentAnnotationValidatorInterface;
use OCA\OpenRegister\Service\ExternalLink\ExternalLinkAnnotationValidator;
use OCA\OpenRegister\Service\ExternalLink\ExternalLinkAnnotationValidatorInterface;
use OCA\OpenRegister\Service\Registry\RegistryAnnotationValidator;
use OCA\OpenRegister\Service\Registry\RegistryAnnotationValidatorInterface;

/**
 * Builds the consent, external-link and registry annotation validators the schema save path runs.
 *
 * The save path lives in the Db layer and has no container: each check builds
 * its validator with `new`, a fresh instance per call, and gets it back typed
 * against the validator's interface. {@see SchemaDeclarationValidators} builds
 * the others.
 */
final class SchemaLinkAndConsentValidators {

	/**
	 * A fresh external-link annotation validator.
	 *
	 * @return ExternalLinkAnnotationValidatorInterface
	 */
	public static function externalLinks(): ExternalLinkAnnotationValidatorInterface {
		return new ExternalLinkAnnotationValidator();
	}//end externalLinks()

	/**
	 * A fresh registry annotation validator.
	 *
	 * @return RegistryAnnotationValidatorInterface
	 */
	public static function registry(): RegistryAnnotationValidatorInterface {
		return new RegistryAnnotationValidator();
	}//end registry()

	/**
	 * A fresh consent annotation validator.
	 *
	 * @return ConsentAnnotationValidatorInterface
	 */
	public static function consent(): ConsentAnnotationValidatorInterface {
		return new ConsentAnnotationValidator();
	}//end consent()
}//end class
