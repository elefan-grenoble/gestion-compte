<?php

namespace App\Controller;

use App\Entity\Formation;
use App\Entity\User;
use App\Service\SearchUserFormHelper;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\HttpFoundation\Request;
use Sensio\Bundle\FrameworkExtraBundle\Configuration\Security;

/**
 * Admin controller.
 *
 * @Route("admin")
 *
 * @Security("is_granted('admin.access')")
 */
class AdminController extends AbstractController
{
    /**
     * Admin panel.
     *
     * @Route("/", name="admin", methods={"GET"})
     *
     * @Security("is_granted('admin.access')")
     */
    public function indexAction(Request $request)
    {
        return $this->render('admin/index.html.twig');
    }

    /**
     * Lists all user entities.
     *
     * @param Request $request, SearchUserFormHelper $formHelper
     *
     * @return Response
     *
     * @Route("/users", name="user_index", methods={"GET","POST"})
     *
     * @Security("is_granted('member.list')")
     */
    public function usersAction(Request $request, SearchUserFormHelper $formHelper)
    {
        $defaults = [
            'withdrawn' => 1,
            'sort' => 'm.member_number',
            'dir' => 'ASC',
        ];
        $form = $formHelper->createMemberFilterForm($this->createFormBuilder(), $defaults);
        $form->handleRequest($request);

        $action = $form->get('action')->getData();

        $qb = $formHelper->initSearchQuery($this->getDoctrine()->getManager());

        if ($form->isSubmitted() && $form->isValid()) {
            $formHelper->processSearchFormData($form, $qb);
            $sort = $form->get('sort')->getData();
            $order = $form->get('dir')->getData();
            $currentPage = $form->get('page')->getData();
        } else {
            $sort = $defaults['sort'];
            $order = $defaults['dir'];
            $currentPage = 1;
            // ?formation=3, or ?formation[]=3&formation[]=5 from the list of permissions
            $formationIds = array_filter(array_map('intval', (array) ($request->query->all()['formation'] ?? [])));
            $formations = $formationIds
                ? $this->getDoctrine()->getManager()->getRepository(Formation::class)->findBy(['id' => $formationIds])
                : [];
            if ($formations) {
                // link from the list of formations: every member with one of these formations, open or closed,
                // set as if the filters were submitted (the field "withdrawn" has a locked default)
                $form->submit(['withdrawn' => '', 'formations' => array_map(static function (Formation $formation): string {
                    return (string) $formation->getId();
                }, $formations)], false);
                $formHelper->processSearchFormData($form, $qb);
            } else {
                $qb = $qb->andWhere('m.withdrawn = :withdrawn')
                    ->setParameter('withdrawn', $defaults['withdrawn'] - 1)
                ;
            }
        }
        $qb = $qb->orderBy($sort, $order);

        // Export CSV
        if ($action == 'csv') {
            $this->denyAccessUnlessGranted('member.export');
            /* NOTE: Ici on devrait utiliser $qb->getQuery()->iterate() pour réellement streamer les résultats de la requête un par un.
             * Appeler ->getResult() agrège tous les résultats dans la variable $members, qui consomme beaucoup de mémoire (~80Mo pour 400 lignes de CSV)
             * Mais Doctrine n'est pas content avec ->iterate() du fait de la requête, qu'il faudrait retravailler.
             *  « Iterate with fetch join in class AppBundle\Entity\Beneficiary using association membership not allowed. »
             */
            $members = $qb->getQuery()->getResult();

            $response = new StreamedResponse(function () use ($members): void {
                $handle = fopen('php://output', 'wb');
                $delimiter = ',';

                $headers = ['Numéro de membre', 'Prénom', 'Nom', 'Email', 'Téléphone', 'Compteur de temps', 'Formations'];
                fputcsv($handle, $headers, $delimiter);

                foreach ($members as $member) {
                    foreach ($member->getBeneficiaries() as $beneficiary) {
                        $row = [
                            $beneficiary->getMemberNumber(),
                            $beneficiary->getFirstname(),
                            $beneficiary->getLastname(),
                            $beneficiary->getEmail(),
                            $beneficiary->getPhone(),
                            (string) round($member->getShiftTimeCount() / 60),
                            /* NOTE: On s'attend à trouver un nombre d'heures dans l'export, comme à l'affichage sur la page.
                            * Or ->getShiftTimeCount renvoie des minutes, d'où la division par 60.
                            */
                            join(', ', $beneficiary->getFormations()->map(function ($f) {
                                return $f->getName();
                            })->toArray()),
                        ];


                        fputcsv($handle, $row, $delimiter);
                    }
                }
                fclose($handle);
            });

            $response->setStatusCode(Response::HTTP_OK);
            $response->headers->set('Content-Encoding', 'UTF-8');
            $response->headers->set('Content-Type', 'application/force-download; charset=UTF-8');
            $response->headers->set('Content-Disposition', 'attachment; filename="membres_' . date('Y-m-d-H-i-s') . '.csv"');

            return $response;

            // Envoyer un mail
        }
        if ($action === 'mail') {
            return $this->redirectToRoute('mail_edit', [
                'request' => $request,
            ], 307);
        }
        $limitPerPage = 25;
        $paginator = new Paginator($qb);
        $resultCount = count($paginator);
        $pageCount = ($resultCount == 0) ? 1 : ceil($resultCount / $limitPerPage);
        $currentPage = ($currentPage > $pageCount) ? $pageCount : $currentPage;

        $paginator
            ->getQuery()
            ->setFirstResult($limitPerPage * ($currentPage - 1)) // set the offset
            ->setMaxResults($limitPerPage) // set the limit
        ;


        return $this->render('admin/user/list.html.twig', [
            'members' => $paginator,
            'form' => $form->createView(),
            'result_count' => $resultCount,
            'current_page' => $currentPage,
            'page_count' => $pageCount,
        ]);
    }

    /**
     * Lists all non-member users.
     *
     * @return Response
     *
     * @Route("/non_member_users", name="non_member_users_list", methods={"GET"})
     *
     * @Security("is_granted('ROLE_ADMIN')")
     */
    public function nonMemberUsersAction(Request $request)
    {
        $em = $this->getDoctrine()->getManager();

        $non_members = $em->getRepository(User::class)->findNonMembers();

        return $this->render('admin/user/non_member_list.html.twig', [
            'non_members' => $non_members,
        ]);
    }

    /**
     * Lists all users with ROLE_ADMIN.
     *
     * @return Response
     *
     * @Route("/admin_users", name="admin_users_list", methods={"GET"})
     *
     * @Security("is_granted('ROLE_ADMIN')")
     */
    public function adminUsersAction(Request $request)
    {
        $em = $this->getDoctrine()->getManager();

        $admins = $em->getRepository(User::class)->findByRole('ROLE_ADMIN');
        $delete_forms = [];
        foreach ($admins as $admin) {
            $delete_forms[$admin->getId()] = $this->createFormBuilder()
                ->setAction($this->generateUrl('user_delete', ['id' => $admin->getId()]))
                ->setMethod('DELETE')
                ->getForm()->createView()
            ;
        }

        return $this->render('admin/user/admin_list.html.twig', [
            'admins' => $admins,
            'delete_forms' => $delete_forms,
        ]);
    }

    /**
     * Lists all roles.
     *
     * @return Response
     *
     * @Route("/roles", name="roles_list", methods={"GET"})
     *
     * @Security("is_granted('ROLE_ADMIN')")
     */
    public function rolesListAction(Request $request)
    {
        $em = $this->getDoctrine()->getManager();

        $roles_hierarchy = $this->getParameter('security.role_hierarchy.roles');
        $roles_list = array_merge(['ROLE_USER'], array_keys($roles_hierarchy));
        $roles_list_enriched = [];

        foreach ($roles_list as $role_code) {
            $role = [];
            $role_icon_key = strtolower($role_code) . '_material_icon';
            $role_name_key = strtolower($role_code) . '_name';
            $role['code'] = $role_code;
            $role['icon'] = $this->get('twig')->getGlobals()[strtolower($role_icon_key)] ?? '';
            $role['name'] = $this->get('twig')->getGlobals()[strtolower($role_name_key)] ?? '';
            $role['children'] = in_array($role_code, array_keys($roles_hierarchy)) ? implode(', ', $roles_hierarchy[$role_code]) : '';
            $role['user_count'] = count($em->getRepository(User::class)->findByRole($role_code));
            array_push($roles_list_enriched, $role);
        }

        return $this->render('admin/user/roles_list.html.twig', [
            'roles' => $roles_list_enriched,
        ]);
    }

    /**
     * Import from CSV.
     *
     * @Route("/importcsv", name="user_import_csv", methods={"GET","POST"})
     *
     * @Security("is_granted('ROLE_SUPER_ADMIN')")
     */
    public function csvImportAction(Request $request, KernelInterface $kernel)
    {
        $form = $this->createFormBuilder()
            ->add('submitFile', FileType::class, ['label' => 'File to Submit'])
            ->add('delimiter', ChoiceType::class, [
                'label' => 'delimiter',
                'choices'  => [
                    'virgule ,' => ',',
                    'point virgule ;' => ';',
                ],
            ])
            // ->add('persist', CheckboxType::class, array('required' => false, 'label' => 'Sauver en base'))
            // ->add('compute', SubmitType::class, array('label' => 'Importer les données'))
            ->getForm()
        ;

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {

            // Get file
            $file = $form->get('submitFile');
            $delimiter = ($form->get('delimiter')) ? $form->get('delimiter')->getData() : ',';
            // $persist = ($form->get('persist')) ? $form->get('persist')->getData() : false;

            // Your csv file here when you hit submit button
            // $data = $file->getData();
            $filename = $file->getData()->getPathName();

            $application = new Application($kernel);
            $application->setAutoExit(false);

            $input = new ArrayInput([
                'command' => 'app:import:users',
                '--delimiter' => $delimiter,
                'file' => $filename,
                '--default_mapping' => true,
            ]);

            // You can use NullOutput() if you don't need the output
            $output = new BufferedOutput();
            $application->run($input, $output);

            // return the output, don't use if you used NullOutput()
            $content = $output->fetch();

            $this->addFlash('notice', 'Le fichier a été traité.');

            return $this->render('admin/user/import_return.html.twig', [
                'content' => $content,
            ]);

        }

        return $this->render('admin/user/import.html.twig', [
            'form' => $form->createView(),
        ]);
    }
}
