<?php

/**
 * Unit tests for BulkJobPass.
 *
 * A pass is one run of a bulk job over its loaded members. It looks a member
 * up by uuid and builds the step an action receives for one object, with the
 * job's parameters, the actor and whether the step commits or only previews.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\BulkJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/bulk-action-jobs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\BulkJob;

use OCA\OpenRegister\BulkAction\BulkActionInterface;
use OCA\OpenRegister\Db\BulkJob;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\BulkJob\BulkJobPass;
use OCP\IUser;
use PHPUnit\Framework\TestCase;

/**
 * Checks member lookup and the step a pass hands to its action.
 */
class BulkJobPassTest extends TestCase
{


    /**
     * Makes a pass over the given members for a job with the given parameters.
     *
     * @param array<string, ObjectEntity> $objects    The loaded members by uuid.
     * @param array|null                  $parameters The job's parameters.
     * @param IUser|null                  $actor      The actor.
     *
     * @return BulkJobPass
     */
    private function pass(array $objects, ?array $parameters, ?IUser $actor): BulkJobPass
    {
        $job = new BulkJob();
        $job->setParameters($parameters);

        return new BulkJobPass(
            job: $job,
            action: $this->createMock(BulkActionInterface::class),
            actor: $actor,
            objects: $objects
        );

    }//end pass()


    /**
     * A loaded member is found by its uuid; an unknown uuid gives null.
     *
     * @return void
     */
    public function testObjectLooksUpALoadedMember(): void
    {
        $first  = new ObjectEntity();
        $second = new ObjectEntity();
        $pass   = $this->pass(objects: ['a-1' => $first, 'b-2' => $second], parameters: null, actor: null);

        $this->assertSame($second, $pass->object('b-2'));
        $this->assertSame($first, $pass->object('a-1'));
        $this->assertNull($pass->object('c-3'));

    }//end testObjectLooksUpALoadedMember()


    /**
     * The step carries the object, the job's parameters, the actor and the commit flag.
     *
     * @return void
     */
    public function testStepForCarriesTheJobParametersAndActor(): void
    {
        $object = new ObjectEntity();
        $actor  = $this->createMock(IUser::class);
        $pass   = $this->pass(objects: [], parameters: ['status' => 'closed'], actor: $actor);

        $commit = $pass->stepFor($object, true);
        $this->assertSame($object, $commit->object);
        $this->assertSame(['status' => 'closed'], $commit->parameters);
        $this->assertSame($actor, $commit->actor);
        $this->assertTrue($commit->commit);

        $this->assertFalse($pass->stepFor($object, false)->commit);

    }//end testStepForCarriesTheJobParametersAndActor()


    /**
     * A job without parameters hands the action an empty array, not null.
     *
     * @return void
     */
    public function testStepForWithoutParametersGivesAnEmptyArray(): void
    {
        $step = $this->pass(objects: [], parameters: null, actor: null)->stepFor(new ObjectEntity(), false);

        $this->assertSame([], $step->parameters);
        $this->assertNull($step->actor);

    }//end testStepForWithoutParametersGivesAnEmptyArray()


}//end class
