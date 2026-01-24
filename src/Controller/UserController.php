<?php

namespace App\Controller;

use App\Entity\User;
use App\Entity\Notification;
use App\Form\ProfileType; // <--- AJOUT
use App\Repository\UserRepository;
use App\Repository\PostRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request; // <--- AJOUT
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\String\Slugger\SluggerInterface; // <--- AJOUT pour les noms de fichiers

class UserController extends AbstractController
{
    /**
     * Affiche la liste de tous les utilisateurs
     */
    #[Route('/users', name: 'app_user_index')]
    public function index(UserRepository $userRepository): Response
    {
        return $this->render('user/index.html.twig', [
            'users' => $userRepository->findAll(),
        ]);
    }

    /**
     * MODIFIER LE PROFIL ET LA PHOTO
     */
    #[Route('/settings/profile', name: 'app_user_edit_profile')]
    public function editProfile(Request $request, EntityManagerInterface $em, SluggerInterface $slugger): Response
    {
        /** @var User $user */
        $user = $this->getUser();
        if (!$user) return $this->redirectToRoute('app_login');

        $form = $this->createForm(ProfileType::class, $user);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Gestion de l'upload de la photo
            $imageFile = $form->get('profilePicture')->getData();

            if ($imageFile) {
                // 1. Supprimer l'ancienne photo physiquement si elle existe
                if ($user->getProfilePicture()) {
                    $oldPath = $this->getParameter('kernel.project_dir') . '/public/uploads/profiles/' . $user->getProfilePicture();
                    if (file_exists($oldPath)) {
                        unlink($oldPath);
                    }
                }

                // 2. Créer un nom unique pour le nouveau fichier
                $newFilename = uniqid() . '-' . $slugger->slug($user->getPseudo()) . '.' . $imageFile->guessExtension();

                // 3. Déplacer le fichier dans le dossier public/uploads/profiles/
                $imageFile->move(
                    $this->getParameter('kernel.project_dir') . '/public/uploads/profiles',
                    $newFilename
                );

                // 4. Mettre à jour le nom en base de données
                $user->setProfilePicture($newFilename);
            }

            $em->flush();
            $this->addFlash('success', 'Votre profil a été mis à jour.');
            return $this->redirectToRoute('app_user_profile', ['pseudo' => $user->getPseudo()]);
        }

        return $this->render('user/edit_profile.html.twig', [
            'form' => $form->createView(),
        ]);
    }

    /**
     * SUPPRIMER LA PHOTO DE PROFIL UNIQUEMENT
     */
    #[Route('/settings/profile/delete-photo', name: 'app_user_delete_photo')]
    public function deletePhoto(EntityManagerInterface $em): Response
    {
        /** @var User $user */
        $user = $this->getUser();
        
        if ($user && $user->getProfilePicture()) {
            $path = $this->getParameter('kernel.project_dir') . '/public/uploads/profiles/' . $user->getProfilePicture();
            if (file_exists($path)) {
                unlink($path);
            }
            $user->setProfilePicture(null);
            $em->flush();
            $this->addFlash('info', 'Photo de profil supprimée.');
        }

        return $this->redirectToRoute('app_user_edit_profile');
    }

    /**
     * Affiche le profil d'un utilisateur spécifique via son PSEUDO
     */
    #[Route('/profile/{pseudo}', name: 'app_user_profile')]
    public function show(string $pseudo, UserRepository $userRepository, PostRepository $postRepository): Response
    {
        $user = $userRepository->findOneBy(['pseudo' => $pseudo]);

        if (!$user) {
            throw $this->createNotFoundException("L'utilisateur " . $pseudo . " n'existe pas.");
        }

        $userPosts = $postRepository->findBy(['author' => $user], ['date' => 'DESC']);

        return $this->render('user/profile.html.twig', [
            'user' => $user,
            'posts' => $userPosts,
        ]);
    }

    /**
     * Gère l'action de s'abonner ou se désabonner
     */
    #[Route('/user/follow/{id}', name: 'app_user_follow')]
    public function follow(User $userToFollow, EntityManagerInterface $em): Response
    {
        /** @var User $currentUser */
        $currentUser = $this->getUser();

        if (!$currentUser) {
            $this->addFlash('error', 'Vous devez être connecté pour suivre un membre.');
            return $this->redirectToRoute('app_login');
        }

        if ($currentUser === $userToFollow) {
            $this->addFlash('error', 'Vous ne pouvez pas vous suivre vous-même.');
            return $this->redirectToRoute('app_user_profile', ['pseudo' => $userToFollow->getPseudo()]);
        }

        if ($currentUser->getFollowing()->contains($userToFollow)) {
            $currentUser->unfollow($userToFollow);
            $this->addFlash('info', 'Vous ne suivez plus ' . $userToFollow->getPseudo());
        } else {
            $currentUser->follow($userToFollow);
            
            $notification = new Notification();
            $notification->setUser($userToFollow);
            $notification->setMessage($currentUser->getPseudo() . " s'est abonné à votre profil !");
            $em->persist($notification);
            
            $this->addFlash('success', 'Vous suivez désormais ' . $userToFollow->getPseudo());
        }

        $em->flush();

        return $this->redirectToRoute('app_user_profile', ['pseudo' => $userToFollow->getPseudo()]);
    }
}