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

    // On injecte le service de hachage de Symfony pour sécuriser nos faux mots de passe
    public function __construct(UserPasswordHasherInterface $hasher)
    {
        $this->hasher = $hasher;
    }

    public function load(ObjectManager $manager): void
    {
        // On initialise
        $faker = Factory::create('fr_FR');

        // ==========================================
        // 1. CRÉATION DES CATÉGORIES
        // ==========================================
        $categoryNames = ['Bricolage', 'Jardinage', 'Garde d\'enfants', 'Informatique', 'Soutien scolaire', 'Déménagement'];
        $categories = [];

        foreach ($categoryNames as $name) {
            $category = new Category();
            $category->setName($name);
            $manager->persist($category); // "Prépare cette catégorie à être sauvegardée"

            $categories[] = $category; // On la stocke dans notre tableau
        }

        // ==========================================
        // 2. CRÉATION DES UTILISATEURS
        // ==========================================
        $users = [];

        for ($i = 0; $i < 10; $i++) {
            $user = new User();
            $user->setEmail($faker->unique()->email())
                ->setFirstname($faker->firstName())
                ->setLastname($faker->lastName())
                ->setPhoneNumber($faker->phoneNumber())
                ->setRoles(['ROLE_USER']);

            $badgesPossibles = [
                'SUPER_VOISIN',   // Équivalent TOP_HELPER
                'NOUVEAU',        // Équivalent NEWBIE
                'DE_CONFIANCE',   // Équivalent TRUSTED
                'RÉACTIF'         // Équivalent FAST_RESPONDER
            ];

            $badges = $faker->randomElements($badgesPossibles, $faker->numberBetween(0, 2));
            $user->setBadges($badges);

            // Le mot de passe (on met 'password' pour tout le monde pour tester facilement)
            $hash = $this->hasher->hashPassword($user, 'password');
            $user->setPassword($hash);

            $manager->persist($user);
            $users[] = $user;
        }

        $manager->flush();
    }
}