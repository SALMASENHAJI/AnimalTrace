<?php

namespace App\Controller;

use App\Repository\PostRepository;
use Knp\Component\Pager\PaginatorInterface; // <--- AJOUT
use Symfony\Component\HttpFoundation\Request; // <--- AJOUT
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HomeController extends AbstractController
{
    #[Route('/', name: 'app_home')]
    public function index(
        PostRepository $postRepository, 
        PaginatorInterface $paginator, // <--- AJOUT
        Request $request // <--- AJOUT
    ): Response
    {
        // 1. On prépare la REQUÊTE (et non les résultats directs)
        // On garde ton tri par date DESC
        $query = $postRepository->createQueryBuilder('p')
            ->orderBy('p.date', 'DESC')
            ->getQuery();

        // 2. On utilise le Paginator pour transformer la requête en objet "SlidingPagination"
        $pagination = $paginator->paginate(
            $query, /* la requête SQL */
            $request->query->getInt('page', 1), /* le numéro de la page dans l'URL */
            6 /* nombre de posts par page */
        );

        // 3. On envoie l'objet de pagination à la vue
        return $this->render('home/index.html.twig', [
            'posts' => $pagination, // C'est maintenant un objet compatible avec knp_pagination_render
        ]);
    }
}