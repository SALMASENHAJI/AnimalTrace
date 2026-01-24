<?php

namespace App\Controller;

use App\Entity\Notification;
use App\Repository\NotificationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
class NotificationController extends AbstractController
{
    /**
     * Affiche la liste des notifications et les marque comme lues.
     */
    #[Route('/notifications', name: 'app_notifications')]
    public function index(NotificationRepository $notificationRepository, EntityManagerInterface $em): Response
    {
        $user = $this->getUser();

        $notifications = $notificationRepository->findBy(
            ['user' => $user],
            ['createdAt' => 'DESC']
        );

        // On marque comme lu uniquement les notifications qui ne le sont pas encore
        $hasUnread = false;
        foreach ($notifications as $notification) {
            if (!$notification->isRead()) {
                $notification->setIsRead(true);
                $hasUnread = true;
            }
        }

        if ($hasUnread) {
            $em->flush();
        }

        return $this->render('notification/index.html.twig', [
            'notifications' => $notifications,
        ]);
    }

    /**
     * Supprime une seule notification.
     */
    #[Route('/notification/delete/{id}', name: 'app_notification_delete', methods: ['POST', 'GET'])]
    public function delete(Notification $notification, EntityManagerInterface $em): Response
    {
        if ($notification->getUser() !== $this->getUser()) {
            throw $this->createAccessDeniedException('Vous ne pouvez pas supprimer cette notification.');
        }

        $em->remove($notification);
        $em->flush();

        $this->addFlash('success', 'Notification supprimée.');

        return $this->redirectToRoute('app_notifications');
    }

    /**
     * Supprime toutes les notifications de l'utilisateur.
     */
    #[Route('/notifications/clear-all', name: 'app_notifications_clear_all', methods: ['GET'])]
    public function clearAll(NotificationRepository $notificationRepository, EntityManagerInterface $em): Response
    {
        $user = $this->getUser();
        $notifications = $notificationRepository->findBy(['user' => $user]);

        if (empty($notifications)) {
            $this->addFlash('warning', 'Aucune notification à supprimer.');
            return $this->redirectToRoute('app_notifications');
        }

        foreach ($notifications as $notification) {
            $em->remove($notification);
        }

        $em->flush();
        $this->addFlash('info', 'Toutes vos notifications ont été supprimées.');

        return $this->redirectToRoute('app_notifications');
    }
}