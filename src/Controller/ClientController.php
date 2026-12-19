<?php

namespace App\Controller;

use App\Entity\Client;
use App\Entity\Service;
use App\Entity\Task;
use App\Form\ClientType;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\HttpFoundation\Request;
use Sensio\Bundle\FrameworkExtraBundle\Configuration\Security;
use Symfony\Component\Form\FormInterface;

/**
 * Task controller.
 *
 * @Route("admin/clients")
 */
class ClientController extends AbstractController
{
    /**
     * Lists all clients.
     *
     * @Route("/", name="client_list", methods={"GET"})
     *
     * @Security("is_granted('ROLE_SUPER_ADMIN')")
     */
    public function listAction()
    {
        $clients = $this->getDoctrine()->getManager()->getRepository(Client::class)->findAll();

        return $this->render('admin/client/list.html.twig', ['clients' => $clients]);
    }

    /**
     * Add new Client //todo put this auto in service création.
     *
     * @Route("/new", name="client_new", methods={"GET","POST"})
     *
     * @Security("is_granted('ROLE_ADMIN')")
     */
    public function newAction(Request $request)
    {

        $form = $this->createForm(ClientType::class);
        $form->get('scopes')->setData([Client::DEFAULT_SCOPE]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $urls = $form->get('urls')->getData();
            $service = $form->get('service')->getData();

            $clientManager = $this->container->get('fos_oauth_server.client_manager.default');

            /** @var Client $client */
            $client = $clientManager->createClient();
            $client->setRedirectUris(explode(',', $urls));
            $client->setAllowedGrantTypes($form->get('grant_types')->getData());
            $client->setAllowedScopes($form->get('scopes')->getData());
            $client->setService($service);
            $clientManager->updateClient($client);

            $this->addFlash('success', 'Le client a bien été créé !');

            return $this->redirectToRoute('client_list');

            //            return $this->redirect($this->generateUrl('fos_oauth_server_authorize', array(
            //                'client_id' => $client->getPublicId(),
            //                'redirect_uri' => $url,
            //                'response_type' => 'code'
            //            )));
        }

        return $this->render('admin/client/new.html.twig', [
            'form' => $form->createView(),
        ]);

    }

    /**
     * edit client.
     *
     * @Route("/{id}/edit", name="client_edit", methods={"GET","POST"})
     *
     * @Security("is_granted('ROLE_SUPER_ADMIN')")
     */
    public function editAction(Request $request, Client $client)
    {

        $em = $this->getDoctrine()->getManager();
        $form = $this->createForm(ClientType::class);
        $form->get('urls')->setData($client->getUrls());
        $form->get('grant_types')->setData($client->getAllowedGrantTypes());
        $form->get('scopes')->setData($client->getAllowedScopes());
        $form->get('service')->setData($client->getService());

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $urls = $form->get('urls')->getData();
            $client->setRedirectUris(explode(',', $urls));
            $service = $form->get('service')->getData();
            $client->setService($service);
            $grant_types = $form->get('grant_types')->getData();
            $client->setAllowedGrantTypes($grant_types);
            $client->setAllowedScopes($form->get('scopes')->getData());

            $em->persist($client);
            $em->flush();

            $this->addFlash('success', 'Le client a bien été édité !');

            return $this->redirectToRoute('client_list');

        }
        if ($form->isSubmitted()) {
            foreach ($form->getErrors(true) as $key => $error) {
                $this->addFlash('error', 'Erreur ' . ($key + 1) . ' : ' . $error->getMessage());
            }
        }

        $delete_form = $this->getDeleteForm($client);

        return $this->render('admin/client/edit.html.twig', [
            'form' => $form->createView(),
            'delete_form' => $delete_form->createView(),
        ]);

    }

    /**
     * delete client.
     *
     * @Route("/{id}", name="client_delete", methods={"DELETE"})
     *
     * @Security("is_granted('ROLE_SUPER_ADMIN')")
     */
    public function deleteAction(Request $request, Client $client)
    {

        $form = $this->getDeleteForm($client);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em = $this->getDoctrine()->getManager();
            $em->remove($client);
            $em->flush();

            $this->addFlash('success', 'Le client a bien été supprimé !');
        }

        return $this->redirectToRoute('client_list');
    }

    /**
     * @return FormInterface
     */
    protected function getDeleteForm(Client $client)
    {
        return $this->createFormBuilder()
            ->setAction($this->generateUrl('client_delete', ['id' => $client->getId()]))
            ->setMethod('DELETE')
            ->getForm()
        ;
    }
}
