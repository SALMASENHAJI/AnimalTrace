<?php

namespace App\Repository;

use App\Entity\Post;
use App\Entity\User; // Importation nécessaire pour le typage
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Post>
 */
class PostRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Post::class);
    }

    /**
     * Récupère les publications de l'entourage (abonnements + soi-même)
     * @return Post[]
     */
    public function findPostsByFollowedUsers(User $user): array
    {
        return $this->createQueryBuilder('p')
            // On cherche les posts dont l'auteur fait partie de mes abonnements
            // OU dont l'auteur est moi-même
            ->where('p.author IN (:following)')
            ->orWhere('p.author = :currentUser')
            ->setParameter('following', $user->getFollowing())
            ->setParameter('currentUser', $user)
            ->orderBy('p.date', 'DESC') // Du plus récent au plus ancien
            ->getQuery()
            ->getResult();
    }

    // Tu peux supprimer les méthodes commentées findByExampleField pour nettoyer ton code
}