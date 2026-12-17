<?php

namespace App\Controller;

use App\Entity\Beneficiary;
use App\Entity\Formation;
use App\Entity\User;
use App\Security\Permission\PermissionCatalog;
use App\Security\Permission\PermissionResolver;
use Doctrine\ORM\EntityManagerInterface;
use Sensio\Bundle\FrameworkExtraBundle\Configuration\Security;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

/**
 * The permissions, who has each one and by which formations.
 *
 * @Route("admin/permissions")
 */
class PermissionController extends AbstractController
{
    /**
     * @Route("/", name="permission_list", methods={"GET"})
     *
     * @Security("is_granted('permission.view')")
     */
    public function listAction(EntityManagerInterface $em, PermissionResolver $resolver): Response
    {
        /** @var Formation[] $formations */
        $formations = $em->getRepository(Formation::class)->findBy([], ['name' => 'ASC']);

        // formation id => ids of its beneficiaries
        $beneficiariesByFormation = [];
        $rows = $em->createQuery('SELECT f.id AS formation, b.id AS beneficiary FROM ' . Beneficiary::class . ' b JOIN b.formations f')->getArrayResult();
        foreach ($rows as $row) {
            $beneficiariesByFormation[$row['formation']][] = $row['beneficiary'];
        }

        // the accounts with roles of their own (not by a formation): former roles, super admin
        $directAccounts = [];
        $rows = $em->createQuery('SELECT u.id, u.roles, b.id AS beneficiary FROM ' . User::class . ' u LEFT JOIN u.beneficiary b WHERE u.roles <> :none')
            ->setParameter('none', serialize([]))
            ->getArrayResult()
        ;
        foreach ($rows as $row) {
            if ($row['roles']) {
                $directAccounts[$row['id']] = ['permissions' => $resolver->resolve($row['roles']), 'beneficiary' => $row['beneficiary']];
            }
        }
        $accountNames = [];
        foreach ($directAccounts ? $em->getRepository(User::class)->findBy(['id' => array_keys($directAccounts)]) : [] as $account) {
            $accountNames[$account->getId()] = (string) $account;
        }

        $sourcesByFormation = [];
        foreach ($formations as $formation) {
            $sourcesByFormation[$formation->getId()] = $resolver->sources($formation->getRoles());
        }

        // the pseudo-formation "Tous les membres": the members listed by default, those with an open membership
        $allMembers = $resolver->allMembers();
        // the pseudo-formation "En créneau": who has it changes with the time, not counted
        $onShift = $resolver->onShift();
        $openMembersCount = (int) $em->createQuery('SELECT COUNT(b.id) FROM ' . Beneficiary::class . ' b JOIN b.membership m WHERE m.withdrawn = false')
            ->getSingleScalarResult()
        ;

        $categories = [];
        foreach (PermissionCatalog::byCategory() as $category => $permissions) {
            foreach ($permissions as $code => $permission) {
                if (in_array($code, $allMembers, true)) {
                    $categories[$category][] = [
                        'permission' => $permission,
                        'allMembers' => true,
                        'onShift' => false,
                        'formations' => [],
                        'count' => $openMembersCount,
                        'direct' => [],
                    ];

                    continue;
                }
                $givenBy = [];
                $beneficiaries = [];
                foreach ($formations as $formation) {
                    if (isset($sourcesByFormation[$formation->getId()][$code])) {
                        $givenBy[] = ['formation' => $formation, 'legacy' => $sourcesByFormation[$formation->getId()][$code]];
                        $beneficiaries += array_fill_keys($beneficiariesByFormation[$formation->getId()] ?? [], true);
                    }
                }
                $direct = [];
                foreach ($directAccounts as $id => $account) {
                    if (in_array($code, $account['permissions'], true) && !isset($beneficiaries[$account['beneficiary']])) {
                        $direct[] = $accountNames[$id] ?? '#' . $id;
                    }
                }
                $categories[$category][] = [
                    'permission' => $permission,
                    'allMembers' => false,
                    'onShift' => in_array($code, $onShift, true),
                    'formations' => $givenBy,
                    'count' => count($beneficiaries),
                    'direct' => $direct,
                ];
            }
        }

        return $this->render('admin/permission/list.html.twig', [
            'categories' => $categories,
        ]);
    }
}
