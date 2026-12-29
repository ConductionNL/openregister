<?php

/**
 * DepartmentMatrixSaveCheck refuses to save a schema whose department matrix is invalid.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\SchemaMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\SchemaMapper;

use Exception;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\Schema\DeclaredActions;
use OCA\OpenRegister\Db\SchemaMapper\DepartmentMatrixSaveCheck;
use OCA\OpenRegister\Service\Rbac\DepartmentMatrixValidator;
use OCA\OpenRegister\Service\Rbac\MatrixShape;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A schema without a matrix, or with a valid one, saves; any finding stops the save with every message.
 */
#[CoversClass(DepartmentMatrixSaveCheck::class)]
#[UsesClass(DepartmentMatrixValidator::class)]
#[UsesClass(DeclaredActions::class)]
#[UsesClass(MatrixShape::class)]
final class DepartmentMatrixSaveCheckTest extends TestCase
{
    /**
     * A schema with a department property and the given authorization.
     *
     * @param array<string, mixed>|null $authorization The authorization block.
     *
     * @return Schema
     */
    private function schema(?array $authorization): Schema
    {
        $schema = new Schema();
        $schema->setProperties(['department' => ['type' => 'string'], 'title' => ['type' => 'string']]);
        $schema->setAuthorization($authorization);

        return $schema;
    }//end schema()

    /**
     * Run the check and return the message it refused with, or null when it passed.
     *
     * @param Schema $schema The schema to check.
     *
     * @return string|null
     */
    private function refusal(Schema $schema): ?string
    {
        try {
            (new DepartmentMatrixSaveCheck())->check(schema: $schema);
        } catch (Exception $exception) {
            return $exception->getMessage();
        }

        return null;
    }//end refusal()

    /**
     * A schema without an authorization block, or without a matrix in it, passes.
     *
     * @return void
     */
    public function testASchemaWithoutAMatrixPasses(): void
    {
        $this->assertNull($this->refusal(schema: $this->schema(authorization: null)));
        $this->assertNull($this->refusal(schema: $this->schema(authorization: ['read' => ['staff']])));
    }//end testASchemaWithoutAMatrixPasses()

    /**
     * A matrix key holding null is no matrix and passes.
     *
     * @return void
     */
    public function testANullMatrixPasses(): void
    {
        $this->assertNull($this->refusal(schema: $this->schema(authorization: ['matrix' => null])));
    }//end testANullMatrixPasses()

    /**
     * A valid matrix on a declared property, with groups as its user source and rows from a provider, passes.
     *
     * @return void
     */
    public function testAValidMatrixPasses(): void
    {
        $matrix = ['field' => 'department', 'userSource' => ['groups' => true], 'rowsFrom' => 'departments'];

        $this->assertNull($this->refusal(schema: $this->schema(authorization: ['matrix' => $matrix])));
    }//end testAValidMatrixPasses()

    /**
     * A matrix that is not an object is refused with the validator's message.
     *
     * @return void
     */
    public function testAMatrixThatIsNotAnObjectIsRefused(): void
    {
        $this->assertSame(
            'authorization.matrix: authorization.matrix must be an object.',
            $this->refusal(schema: $this->schema(authorization: ['matrix' => 'department']))
        );
    }//end testAMatrixThatIsNotAnObjectIsRefused()

    /**
     * Every finding is in the refusal, joined by spaces, in the validator's order.
     *
     * @return void
     */
    public function testEveryFindingIsInTheRefusal(): void
    {
        $matrix = ['field' => 'afdeling', 'rowsFrom' => 'departments'];

        $this->assertSame(
            'authorization.matrix: The matrix field "afdeling" is not a property of this schema.'
            . " A matrix must declare where a user's own values come from.",
            $this->refusal(schema: $this->schema(authorization: ['matrix' => $matrix]))
        );
    }//end testEveryFindingIsInTheRefusal()
}//end class
