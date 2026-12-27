<?php

namespace App\Controller;

use App\Entity\Beneficiary;
use App\Entity\Membership;
use App\Entity\User;
use Sensio\Bundle\FrameworkExtraBundle\Configuration\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Annotation\Route;

/**
 * Who the bearer token belongs to: lets a tool that signed a member in with
 * the password grant know who it is, and what the member is allowed to do.
 *
 * It only tells about the user of the token: the contact details are the
 * ones of that very user. See AbstractApiController for the format of the
 * answers.
 *
 * @Route("api/v1")
 */
class ApiMeController extends AbstractApiController
{
    /**
     * @Route("/me", name="api_v1_me", methods={"GET"})
     *
     * @Security("is_granted('ROLE_USER') and is_granted('ROLE_API_ME_READ')")
     */
    public function meAction(): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();

        /** @var null|Beneficiary $beneficiary a technical account has none */
        $beneficiary = $user->getBeneficiary();

        /** @var null|Membership $membership */
        $membership = $beneficiary ? $beneficiary->getMembership() : null;

        return new JsonResponse([
            'userId' => $user->getId(),
            'username' => $user->getUsername(),
            'email' => $user->getEmail(),
            'roles' => array_values(array_unique($user->getRoles())),
            'beneficiary' => $beneficiary ? [
                'id' => $beneficiary->getId(),
                'firstname' => $beneficiary->getFirstname(),
                'lastname' => $beneficiary->getLastname(),
            ] : null,
            'membership' => $membership ? [
                'memberNumber' => (int) $membership->getMemberNumber(), // a bigint column: a string for Doctrine
                'withdrawn' => (bool) $membership->getWithdrawn(),
                'frozen' => (bool) $membership->getFrozen(),
            ] : null,
        ]);
    }
}
