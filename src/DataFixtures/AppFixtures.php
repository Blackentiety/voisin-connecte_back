<?php

namespace App\DataFixtures;

use App\Entity\Category;
use App\Entity\User;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Faker\Factory;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class AppFixtures extends Fixture
{
    private UserPasswordHasherInterface $hasher;

    public function __construct(UserPasswordHasherInterface $hasher)
    {
        $this->hasher = $hasher;
    }

    public function load(ObjectManager $manager): void
    {

        $faker = Factory::create('fr_FR');

        // ==========================================
        // 1. CRÉATION DES CATÉGORIES
        // ==========================================
        $categoryNames = ['Bricolage', 'Jardinage', 'Garde d\'enfants', 'Informatique', 'Soutien scolaire', 'Déménagement'];
        $categories = [];

        foreach ($categoryNames as $name) {
            $category = new Category();
            $category->setName($name);
            $manager->persist($category);

            $categories[] = $category;
        }

        // ==========================================
        // 2. CRÉATION DES UTILISATEURS
        // ==========================================
        $users = [];
        $badgesPossibles = ['SUPER_VOISIN', 'NOUVEAU', 'DE_CONFIANCE', 'RÉACTIF'];

        for ($i = 0; $i < 10; $i++) {
            $user = new User();
            $user->setEmail($faker->unique()->email())
                ->setFirstname($faker->firstName())
                ->setLastname($faker->lastName())
                ->setPhoneNumber($faker->phoneNumber())
                ->setRoles(['ROLE_USER'])
                // On ajoute la fameuse date de création (inscription dans l'année écoulée)
                ->setCreatedAt(\DateTimeImmutable::createFromMutable($faker->dateTimeBetween('-1 year')));

            // Distribution aléatoire des badges français
            $badges = $faker->randomElements($badgesPossibles, $faker->numberBetween(0, 2));
            $user->setBadges($badges);

            // Sécurisation du mot de passe ('password' pour tout le monde)
            $hash = $this->hasher->hashPassword($user, 'password');
            $user->setPassword($hash);

            $manager->persist($user);
            $users[] = $user;
        }

        // On envoie la requête à MariaDB
        $manager->flush();
    }
}