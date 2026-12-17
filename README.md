# 🐾 AnimalTrace

Plateforme sociale pour les amoureux des animaux : partager des moments et suivre les aventures d'autres animaux.

## Fonctionnalités

- Inscription, connexion et modification du profil
- Publications : création, modification, suppression
- Commentaires et mentions « J'aime »
- Abonnement à d'autres utilisateurs et fil « Mon entourage »
- Notifications

## Technologies

PHP 8.2+, Symfony 7.4, Doctrine ORM, Twig, Bootstrap, MySQL

## Installation

```bash
composer install
# Définir DATABASE_URL et APP_SECRET dans un fichier .env.local
php bin/console doctrine:database:create
php bin/console doctrine:migrations:migrate
php -S 127.0.0.1:8000 -t public
```
