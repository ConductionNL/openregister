<?php

/**
 * RelationDeclarationValidators: the relation validators a schema save builds.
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

use OCA\OpenRegister\Service\Relation\LinkExposure;
use OCA\OpenRegister\Service\Relation\LinkExposureInterface;
use OCA\OpenRegister\Service\Relation\RelationAnnotationValidator;
use OCA\OpenRegister\Service\Relation\RelationAnnotationValidatorInterface;
use OCA\OpenRegister\Service\Relation\RelationTypeResolver;
use OCA\OpenRegister\Service\Relation\RelationTypeResolverInterface;

/**
 * Builds the relation validators the schema save path runs.
 *
 * Reached through SchemaDeclarationValidators::relations(). Each method builds
 * a fresh instance and hands it back typed against its interface, so the Db
 * layer names the interface and never the class that implements it.
 *
 * @spec openspec/specs/referential-integrity/spec.md
 */
final class RelationDeclarationValidators {

	/**
	 * A fresh relation annotation validator.
	 *
	 * @return RelationAnnotationValidatorInterface
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	public function relation(): RelationAnnotationValidatorInterface {
		return new RelationAnnotationValidator();
	}//end relation()

	/**
	 * A fresh reader of what a relation exposes.
	 *
	 * @return LinkExposureInterface
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	public function linkExposure(): LinkExposureInterface {
		return new LinkExposure();
	}//end linkExposure()

	/**
	 * A fresh relation type resolver.
	 *
	 * @return RelationTypeResolverInterface
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	public function relationTypes(): RelationTypeResolverInterface {
		return new RelationTypeResolver();
	}//end relationTypes()
}//end class
