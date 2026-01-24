<?php

namespace App\Controller;

use App\Entity\Post;
use App\Entity\Comment;
use App\Entity\User;
use App\Entity\Notification;
use App\Form\PostType;
use App\Form\CommentType;
use App\Repository\PostRepository;
use Doctrine\ORM\EntityManagerInterface;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

class PostController extends AbstractController
{
    /**
     * ACCUEIL GLOBAL : Liste tous les posts avec pagination
     */
    #[Route('/', name: 'app_home')]
    public function index(PostRepository $postRepository, PaginatorInterface $paginator, Request $request): Response
    {
        $query = $postRepository->createQueryBuilder('p')
            ->orderBy('p.date', 'DESC')
            ->getQuery();

        $pagination = $paginator->paginate(
            $query, 
            $request->query->getInt('page', 1), 
            6 
        );

        return $this->render('post/index.html.twig', [
            'posts' => $pagination,
        ]);
    }

    /**
     * ENTOURAGE : Posts des utilisateurs suivis avec pagination
     */
    #[Route('/mon-entourage', name: 'app_post_feed')]
    public function feed(PostRepository $postRepository, PaginatorInterface $paginator, Request $request): Response
    {
        /** @var User $user */
        $user = $this->getUser();
        
        if (!$user) {
            return $this->redirectToRoute('app_login');
        }

        $query = $postRepository->findPostsByFollowedUsers($user);

        $pagination = $paginator->paginate(
            $query,
            $request->query->getInt('page', 1),
            2
        );

        return $this->render('post/feed.html.twig', [
            'posts' => $pagination,
        ]);
    }

    /**
     * NOUVEAU POST
     */
    #[Route('/post/new', name: 'app_post_new')]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        $post = new Post();
        $form = $this->createForm(PostType::class, $post);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $post->setAuthor($this->getUser());
            $post->setDate(new \DateTimeImmutable()); 
            
            $entityManager->persist($post);
            $entityManager->flush();

            $this->addFlash('success', 'Votre post a été publié !');
            return $this->redirectToRoute('app_home');
        }

        return $this->render('post/new.html.twig', [
            'form' => $form->createView(),
        ]);
    }

    /**
     * VOIR UN POST : Affiche le post seul et gère les commentaires
     */
    #[Route('/post/{id}', name: 'app_post_show', methods: ['GET', 'POST'], requirements: ['id' => '\d+'])]
    public function show(Post $post, Request $request, EntityManagerInterface $entityManager): Response
    {
        $comment = new Comment();
        $form = $this->createForm(CommentType::class, $comment);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var User $user */
            $user = $this->getUser();

            if (!$user) {
                $this->addFlash('error', 'Vous devez être connecté pour commenter.');
                return $this->redirectToRoute('app_login');
            }

            $comment->setAuthor($user);
            $comment->setPost($post);
            $comment->setCreatedAt(new \DateTimeImmutable());

            $entityManager->persist($comment);

            if ($user !== $post->getAuthor()) {
                $notification = new Notification();
                $notification->setUser($post->getAuthor());
                $notification->setMessage($user->getPseudo() . " a commenté votre publication.");
                $entityManager->persist($notification);
            }

            $entityManager->flush();
            $this->addFlash('success', 'Commentaire ajouté !');
            return $this->redirectToRoute('app_post_show', ['id' => $post->getId()]);
        }

        return $this->render('post/show.html.twig', [
            'post' => $post,
            'commentForm' => $form->createView(),
        ]);
    }

    /**
     * SUPPRIMER UN COMMENTAIRE
     */
    #[Route('/comment/delete/{id}', name: 'app_comment_delete', methods: ['POST'])]
    public function deleteComment(Comment $comment, Request $request, EntityManagerInterface $entityManager): Response
    {
        if ($comment->getAuthor() !== $this->getUser()) {
            throw $this->createAccessDeniedException('Vous ne pouvez pas supprimer ce commentaire.');
        }

        $postId = $comment->getPost()->getId();

        if ($this->isCsrfTokenValid('delete_comment' . $comment->getId(), $request->request->get('_token'))) {
            $entityManager->remove($comment);
            $entityManager->flush();
            $this->addFlash('success', 'Commentaire supprimé.');
        }

        return $this->redirectToRoute('app_post_show', ['id' => $postId]);
    }

    /**
     * MODIFIER UN POST
     */
    #[Route('/post/edit/{id}', name: 'app_post_edit')]
    public function edit(Post $post, Request $request, EntityManagerInterface $entityManager): Response
    {
        if ($post->getAuthor() !== $this->getUser()) {
            throw $this->createAccessDeniedException('Vous ne pouvez pas modifier ce post.');
        }

        $form = $this->createForm(PostType::class, $post);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();
            $this->addFlash('success', 'Post mis à jour !');
            return $this->redirectToRoute('app_post_show', ['id' => $post->getId()]);
        }

        return $this->render('post/edit.html.twig', [
            'post' => $post,
            'form' => $form->createView(),
        ]);
    }

    /**
     * SUPPRIMER UN POST
     */
    #[Route('/post/delete/{id}', name: 'app_post_delete', methods: ['POST'])]
    public function delete(Post $post, Request $request, EntityManagerInterface $entityManager): Response
    {
        if ($post->getAuthor() !== $this->getUser()) {
            $this->addFlash('error', 'Accès refusé.');
            return $this->redirectToRoute('app_home');
        }

        if ($this->isCsrfTokenValid('delete' . $post->getId(), $request->request->get('_token'))) {
            $entityManager->remove($post);
            $entityManager->flush();
            $this->addFlash('success', 'Post supprimé.');
        }

        return $this->redirectToRoute('app_home');
    }

    /**
     * LIKE : Ajout de Request $request pour corriger l'erreur de referer
     */
    #[Route('/post/like/{id}', name: 'app_post_like')]
    public function like(Post $post, EntityManagerInterface $entityManager, Request $request): Response
    {
        /** @var User $currentUser */
        $currentUser = $this->getUser();

        if (!$currentUser) {
            $this->addFlash('error', 'Vous devez être connecté pour liker.');
            return $this->redirectToRoute('app_login');
        }

        $post->setLikes(($post->getLikes() ?? 0) + 1);

        if ($currentUser !== $post->getAuthor()) {
            $notification = new Notification();
            $notification->setUser($post->getAuthor());
            $notification->setMessage($currentUser->getPseudo() . " a aimé votre publication.");
            $entityManager->persist($notification);
        }

        $entityManager->flush();

        $referer = $request->headers->get('referer') ?? $this->generateUrl('app_home');
        return $this->redirect($referer);
    }

    /**
     * UNLIKE
     */
    #[Route('/post/unlike/{id}', name: 'app_post_unlike')]
    public function unlike(Post $post, EntityManagerInterface $entityManager, Request $request): Response
    {
        if (!$this->getUser()) {
            return $this->redirectToRoute('app_login');
        }

        if ($post->getLikes() > 0) {
            $post->setLikes($post->getLikes() - 1);
            $entityManager->flush();
        }

        $referer = $request->headers->get('referer') ?? $this->generateUrl('app_home');
        return $this->redirect($referer);
    }
}