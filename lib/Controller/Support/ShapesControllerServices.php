<?php

/**
 * OpenRegister Shapes Controller Services
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Service\Object\PermissionCheckInterface;
use OCA\OpenRegister\Service\Shacl\AttachedSlices;
use OCA\OpenRegister\Service\Shacl\ShapeGenerator;
use OCA\OpenRegister\Service\Shacl\ShapeTarget;
use OCA\OpenRegister\Service\Shacl\ShapeUnion;
use OCP\IURLGenerator;
use OCP\IUserSession;

/**
 * The collaborators of ShapesController.
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
 */
final class ShapesControllerServices {
	/**
	 * Bundle the services.
	 *
	 * @param SchemaCatalogInterface   $catalog      The register and schema mappers.
	 * @param IUserSession             $userSession  Tells a signed-in caller from an anonymous one.
	 * @param PermissionCheckInterface $permissions  Answers whether a schema is readable anonymously.
	 * @param ShapeGenerator           $generator    Writes a schema's generated shape.
	 * @param ShapeUnion               $union        Adds the attached slices to it.
	 * @param IURLGenerator            $urlGenerator Builds the shape document's own URL.
	 * @param AttachedSlices           $slices       Reads one attached slice for download.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
	 */
	public function __construct(
		public readonly SchemaCatalogInterface $catalog,
		public readonly IUserSession $userSession,
		public readonly PermissionCheckInterface $permissions,
		public readonly ShapeGenerator $generator,
		public readonly ShapeUnion $union,
		public readonly IURLGenerator $urlGenerator,
		public readonly AttachedSlices $slices=new AttachedSlices(),
	) {
	}//end __construct()

	/**
	 * Who may read which schema document, and how it is cached.
	 *
	 * @return SchemaDocumentAccess The access rules over these collaborators.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
	 */
	public function documentAccess(): SchemaDocumentAccess {
		return new SchemaDocumentAccess(catalog: $this->catalog, userSession: $this->userSession, permissions: $this->permissions);
	}//end documentAccess()

	/**
	 * A schema's shapes document: its generated shape with the attached slices unioned in.
	 *
	 * @param Register $register The register the schema is read in.
	 * @param Schema   $schema   The schema.
	 * @param string   $shapeUrl The shape document's own URL.
	 *
	 * @return \EasyRdf\Graph The document.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
	 */
	public function shapesGraph(Register $register, Schema $schema, string $shapeUrl): \EasyRdf\Graph {
		$generated = $this->generator->forSchema(target: new ShapeTarget(schema: $schema, register: $register, shapeUrl: $shapeUrl));

		return $this->union->serve(generated: $generated, schema: $schema);
	}//end shapesGraph()
}//end class
